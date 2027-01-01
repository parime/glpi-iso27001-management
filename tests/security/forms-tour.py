#!/usr/bin/env python3
"""Parcours des formulaires : combien de front/*.form.php sont vraiment affichés avec le jeu de données ?

Un formulaire du plugin est soit une page (fiche ouverte par ?id=), soit la seule adresse d'envoi d'un
formulaire affiché dans l'onglet d'une autre fiche. Le script ouvre les fiches données par
« setup.php forms », chacun de leurs onglets, les pages de front/, puis les pages liées, et relève
l'adresse de chaque formulaire rencontré. Il signale aussi les pages en erreur, les erreurs
JavaScript et, avec FORMS_AXE=1, les violations axe-core des fiches et de leurs onglets.

Usage : forms-tour.py <url> <compte:mot de passe> <fichier JSON de « setup.php forms »> <rapport.json>
Variables : FORMS_SHARD=i/n (tranches parallèles), FORMS_AXE=1.
Rapport commun à plusieurs tranches : forms-tour.py --report <rapport.json>...
Couverture insuffisante (formulaire jamais affiché et absent de forms-not-covered.txt) : code 1.
"""
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
FRONT = os.path.join(HERE, '..', '..', 'front')
TAB_LINKS = '#tabspanel a.nav-link[data-glpi-ajax-content]'
LOADED = """() => {
  const pane = document.querySelector('.tab-pane.active[id^="tab-"]');
  return pane && pane.textContent.trim() !== ''
    && !pane.querySelector(':scope > .spinner-border, :scope > * > .spinner-border');
}"""
FORMS = """() => [...document.querySelectorAll('form[action*="/plugins/grcmanager/front/"], [data-action*=".form.php"],'
  + '[formaction*="/plugins/grcmanager/front/"]')].map(f => (f.getAttribute('action') || '') + ' '
  + (f.getAttribute('formaction') || '') + ' ' + (f.dataset.action || '')).join(' ')"""
LINKS = """() => [...document.querySelectorAll('a[href*="/plugins/grcmanager/front/"]')]
  .map(a => a.getAttribute('href'))"""
CONTENT = """() => {
  const copy = document.documentElement.cloneNode(true);
  copy.querySelectorAll('script').forEach(node => node.remove());
  return copy.outerHTML;
}"""
SKIP = ('.export.php', '.pdf.php', '.csv.php', '.ics.php', '.public.php', '.download.php', '.send.php')
FAILURE = re.compile(r'Fatal error|Uncaught |Twig.{0,20}Error|glpi-debug-alert|<b>(?:Warning|Notice|Deprecated)</b>')


def form_files():
    return sorted(n for n in os.listdir(FRONT) if n.endswith('.form.php'))


def not_covered():
    reasons = {}
    with open(os.path.join(HERE, 'forms-not-covered.txt'), encoding='utf-8') as fh:
        for line in fh:
            name, _, reason = line.strip().partition(' ')
            if name and not name.startswith('#'):
                reasons[name] = reason.strip()
    return reasons


class Tour:
    def __init__(self, page, base, password, axe):
        self.page, self.base, self.password, self.axe = page, base, password, axe
        self.seen, self.errors, self.violations, self.where = {}, [], {}, ''
        self.links = {}  # une adresse par page et jeu de paramètres
        self.watch()

    def watch(self):
        self.page.set_default_timeout(60000)
        # « Quitter la page ? » d'un formulaire ouvert : oui ; toute autre question : non.
        self.page.on('dialog', lambda dialog: dialog.accept() if dialog.type == 'beforeunload' else dialog.dismiss())
        self.page.on('pageerror', lambda exc: self.errors.append([self.where, 'JavaScript : ' + str(exc)[:300]]))

    def collect(self):
        # Une page front/X.form.php affichée est elle-même un formulaire.
        page = re.search(r'/front/([a-z0-9_]+\.form\.php)', self.page.url)
        if page and '/plugins/grcmanager/' in self.page.url:
            self.seen.setdefault(page.group(1), self.where)
        found = re.findall(r'/front/([a-z0-9_]+\.form\.php)', self.page.evaluate(FORMS))
        for name in found:
            self.seen.setdefault(name, self.where)
        for link in self.page.evaluate(LINKS):
            page = re.search(r'/plugins/grcmanager/front/([a-z0-9_.]+\.php)\?([^#]+)', link)
            if page and not page.group(1).endswith(SKIP):
                names = {part.partition('=')[0] for part in page.group(2).split('&')} - {'forcetab'}
                # Fiches : déjà ouvertes, onglet par onglet.
                if names and not (page.group(1).endswith('.form.php') and 'id' in names):
                    self.links.setdefault(page.group(1) + ' ' + ' '.join(sorted(names)), page.group(0))
        # Sans les scripts : axe-core contient lui-même des messages d'erreur.
        match = FAILURE.search(self.page.evaluate(CONTENT))
        if match:
            self.errors.append([self.where, 'PHP : ' + match.group(0)])

    def check(self):
        if self.axe is None:
            return
        import importlib
        audit = importlib.import_module('a11y-audit')
        self.page.wait_for_timeout(500)  # fondu de l'onglet, puis corrections de grcmanager-a11y.js
        for v in self.page.evaluate(audit.RUN, [audit.CORE, audit.TAGS]):
            self.violations.setdefault(v['id'], []).append([self.where, v['impact'], v['count'], v['examples']])

    def rest(self, delay=4000):
        try:
            self.page.wait_for_load_state('networkidle', timeout=delay)
        except Exception:  # onglet qui interroge le serveur en continu
            pass

    def open(self, path, again=False):
        self.where = path
        try:
            resp = self.page.goto(self.base + path, wait_until='load')
        except Exception as exc:
            if 'Download' in str(exc):
                return None
            # Chromium à court de mémoire : nouvel onglet du navigateur, un seul nouvel essai.
            if 'crash' in str(exc) and not again:
                self.page = self.page.context.new_page()
                self.watch()
                return self.open(path, True)
            return self.errors.append([path, str(exc)[:200]])
        status = resp.status if resp else 0
        # Sans paramètre ou en adresse d'envoi, un refus 4xx est la réponse voulue.
        if status >= 500 or (status >= 400 and '?' in path and '.form.php' not in path):
            self.errors.append([path, 'HTTP %d' % status])
        if status != 200 or 'text/html' not in resp.headers.get('content-type', ''):
            return None
        self.rest()
        # GLPI 12 : mot de passe redemandé avant d'afficher un compte.
        if '/ReAuth/' in self.page.url:
            self.page.fill('input[name="user_input"]', self.password)
            self.page.click('form[action$="/ReAuth/Verify"] button[type="submit"]')
            self.page.wait_for_load_state('load')
            self.rest()
        return self.page.url

    def subform(self):
        """Bouton « Ajouter » de GLPI qui charge le formulaire dans l'onglet (coût, tâche d'un incident)."""
        found = self.page.evaluate("""() => {
          const button = document.querySelector('.tab-pane.active[id^="tab-"] [onclick*="viewAdd"]')
            || document.querySelector('.action-task.answer-action');
          if (button !== null) { button.click(); }
          return button !== null;
        }""")
        if found:
            self.page.wait_for_timeout(500)
            self.rest()

    def record(self, path):
        url = self.open(path)
        if url is None:
            return
        if self.axe is not None:
            self.page.add_script_tag(content=self.axe)
        keys = self.page.evaluate("""(sel) => [...document.querySelectorAll(sel)].map(a => decodeURIComponent(
          ((a.getAttribute('href') || '').match(/forcetab=([^&]+)/) || ['', ''])[1]))""", TAB_LINKS)
        self.subform()
        self.collect()
        self.check()
        for index, key in enumerate(keys):
            tab = self.page.locator(TAB_LINKS).nth(index)
            # Un seul onglet : GLPI cache la liste, le contenu est déjà affiché.
            if 'grcmanager' not in key.lower() or not tab.is_visible():
                continue
            self.where = path + '#' + key
            try:
                tab.click(timeout=10000)
                self.page.wait_for_function(LOADED, timeout=20000)
                self.rest()
                self.subform()
                self.collect()
                self.check()
            except Exception as exc:
                self.errors.append([self.where, type(exc).__name__ + ' ' + str(exc)[:200]])


def tour(base, account, source, out):
    from playwright.sync_api import sync_playwright
    login, _, password = account.partition(':')
    with open(source, encoding='utf-8') as fh:
        paths = json.load(fh)
    paths += ['/plugins/grcmanager/front/' + n for n in sorted(os.listdir(FRONT))
              if n.endswith('.php') and not n.endswith(SKIP + ('.form.php',))] + ['/front/preference.php']
    shard, _, count = os.environ.get('FORMS_SHARD', '1/1').partition('/')
    axe = None
    if os.environ.get('FORMS_AXE', '') == '1':
        import importlib
        sys.path.insert(0, HERE)
        argv, sys.argv = sys.argv, ['a11y-audit.py', base, account, out, out]
        axe = importlib.import_module('a11y-audit').axe_source()
        sys.argv = argv
    with sync_playwright() as p:
        browser = p.chromium.launch()
        context = browser.new_context(viewport={'width': 1440, 'height': 1000}, bypass_csp=True)
        page = context.new_page()
        page.goto(base + '/index.php')
        page.fill('input[name="login_name"]', login)
        page.fill('input[type="password"]', password)
        page.click('button[type="submit"]')
        page.wait_for_load_state('load')
        run = Tour(page, base, password, axe)
        for path in paths[int(shard) - 1::int(count)]:
            if '.form.php?id=' in path or path == '/front/preference.php':
                run.record(path)
            elif run.open(path) is not None:
                run.collect()
        # Pages ouvertes par un lien (grille d'un système d'IA, évaluation d'un produit, cotation...).
        done = set()
        while set(run.links) - done:
            key = min(set(run.links) - done)
            done.add(key)
            if run.open(run.links[key]) is not None:
                run.collect()
        browser.close()
    with open(out, 'w', encoding='utf-8') as fh:
        json.dump({'seen': run.seen, 'errors': run.errors, 'violations': run.violations}, fh, ensure_ascii=False,
                  indent=1, sort_keys=True)
    return report([out]) if count == '1' else 0


def report(files):
    seen, errors, violations = {}, [], {}
    for path in files:
        with open(path, encoding='utf-8') as fh:
            data = json.load(fh)
        for name, where in data['seen'].items():
            seen.setdefault(name, where)
        errors += data['errors']
        for rule, found in data['violations'].items():
            violations.setdefault(rule, []).extend(found)
    forms, known = form_files(), not_covered()
    missing = [n for n in forms if n not in seen]
    print('%d formulaires sur %d affichés' % (len(forms) - len(missing), len(forms)))
    for name in missing:
        print('  jamais affiché : %s %s' % (name, known.get(name, '(sans raison : compléter le jeu de données)')))
    for name in sorted(set(known) & set(seen)):
        print('  à retirer de forms-not-covered.txt : ' + name)
    for where, why in errors:
        print('ERREUR %s : %s' % (where, why))
    for rule, found in sorted(violations.items()):
        print('axe %s : %d onglets, ex. %s' % (rule, len(found), found[0]))
    return 1 if errors or [n for n in missing if n not in known] else 0


if __name__ == '__main__':
    if sys.argv[1:2] == ['--report']:
        sys.exit(report(sys.argv[2:]))
    sys.exit(tour(sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3], sys.argv[4]))
