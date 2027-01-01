"""Affichage étroit et agrandi, messages d'erreur et tableaux défilants (issue #663).

Complète a11y-check.py (axe-core) et a11y-keyboard.py (touche Tab) par ce qu'ils ne mesurent pas :
- redistribution (WCAG 1.4.10, RGAA 10.11) : à 320 px de large, puis à 720 px (équivalent d'un zoom de
  200 % sur un écran de 1440 px, WCAG 1.4.4, RGAA 10.4), la page ne défile pas dans les deux sens. Les
  éléments du plugin qui dépassent sont listés, sauf ceux d'un cadre qui défile seul (tableau, carte) ;
- cadres qui défilent (WCAG 2.1.1) : atteints au clavier, ou un élément qu'ils contiennent l'est ;
- champs obligatoires laissés vides (WCAG 3.3.1, RGAA 11.10) : après l'envoi, chaque champ refusé porte
  aria-invalid et un message relié par aria-describedby. Le navigateur bloque l'envoi : rien n'est créé ;
- aides de champ (WCAG 1.3.1, RGAA 11.1) : textes d'aide reliés à aucun champ, comptés pour information.

Usage : python3 a11y-reflow.py <url GLPI> <dossier front/> [identifiant] [mot de passe]
Variables : A11Y_PAGES=a.php,b.form.php (ces pages seulement) ; A11Y_WIDTHS=320,720 ;
A11Y_URLS=<adresse>|<adresse> (pages publiques, avec leur jeton, ouvertes en plus sans session) ;
A11Y_RECORDS=1 : aussi la première fiche de chaque liste, onglet affiché à l'ouverture.
Code de retour 1 si un défaut est trouvé.
"""
import os
import re
import sys

from playwright.sync_api import sync_playwright

BASE = sys.argv[1].rstrip('/')
FRONT = sys.argv[2]
LOGIN = sys.argv[3] if len(sys.argv) > 3 else 'glpi'
PASSWORD = sys.argv[4] if len(sys.argv) > 4 else 'glpi'
WIDTHS = [int(w) for w in os.environ.get('A11Y_WIDTHS', '320,720').split(',')]
SKIP_SUFFIXES = ('.download.php', '.export.php', '.pdf.php', '.json.php', '.ajax.php')

# Éléments de GLPI, qui ne se corrigent pas dans le plugin (comme dans a11y-check.py).
CORE = ('header, aside, .navbar, .search-pager, .search-container, .select2-container, .flatpickr-calendar, '
        '.debug-card, .toast-container, #tabspanel, [id^="tabspanel-select"], .tox, .tox-tinymce, '
        '.dashboard, .fileupload, .itil-object, .itil-footer, .timeline-buttons')

OVERFLOW = """(core) => {
  const root = document.documentElement, width = root.clientWidth, found = [];
  const main = document.querySelector('main') || document.body;
  const scrolls = (el) => {
    // Un élément en position absolue sort d'un cadre qui défile sans être lui-même positionné.
    let out = getComputedStyle(el).position === 'absolute';
    for (let n = el.parentElement; n && n !== main; n = n.parentElement) {
      const style = getComputedStyle(n);
      if (out && style.position === 'static') continue;
      if (['auto', 'scroll', 'hidden', 'clip'].includes(style.overflowX)) return true;
      out = style.position === 'absolute';
    }
    return false;
  };
  const path = (e) => e.tagName.toLowerCase() + (e.id ? '#' + e.id : '')
    + (e.classList.length ? '.' + [...e.classList].slice(0, 3).join('.') : '');
  const seen = [];
  main.querySelectorAll('*').forEach((el) => {
    const r = el.getBoundingClientRect();
    if (r.width < 1 || r.height < 1 || r.right + window.scrollX <= width + 1) return;
    if (el.closest(core) || scrolls(el) || seen.some((s) => s.contains(el))) return;
    if (getComputedStyle(el).visibility === 'hidden') return;
    seen.push(el);
    found.push((el.parentElement ? path(el.parentElement) + ' > ' : '') + path(el) + ' (' + Math.round(r.right - width) + ' px)');
  });
  return {scroll: root.scrollWidth - width, found: found.slice(0, 8)};
}"""

SCROLLERS = """(core) => [...(document.querySelector('main') || document.body).querySelectorAll('div, section, pre')].filter((el) => {
  if (el.closest(core) || el.scrollWidth <= el.clientWidth + 1 || el.clientWidth < 2) return false;
  if (!['auto', 'scroll'].includes(getComputedStyle(el).overflowX)) return false;
  return el.tabIndex < 0 && !el.querySelector('a[href], button:not([disabled]), input:not([type="hidden"]), select, textarea, [tabindex="0"]');
}).map((el) => el.id || el.className).slice(0, 5)"""

ERRORS = """(core) => {
  const scope = document.querySelector('main') || document.body, bad = [];
  let tested = 0;
  scope.querySelectorAll('form').forEach((form) => {
    if (form.closest(core)) return;
    const fields = [...form.elements].filter((f) => f.willValidate && !f.checkValidity() && !f.closest(core)
      && f.getClientRects().length > 0);
    fields.forEach((f) => {
      tested += 1;
      const ids = (f.getAttribute('aria-describedby') || '').split(/\\s+/).filter(Boolean);
      const text = ids.map((id) => (document.getElementById(id) || {}).textContent || '').join(' ');
      if (f.getAttribute('aria-invalid') !== 'true' || !text.includes(f.validationMessage)) bad.push(f.name || f.id);
    });
  });
  return {tested, bad};
}"""

HINTS = """(core) => { const ids = new Set();
  document.querySelectorAll('[aria-describedby]').forEach((e) => e.getAttribute('aria-describedby').split(/\\s+/).forEach((i) => ids.add(i)));
  const all = [...(document.querySelector('main') || document.body).querySelectorAll('.form-hint, .form-text')].filter((e) => !e.closest(core));
  return [all.length, all.filter((e) => !ids.has(e.id)).length]; }"""


def login(page):
    page.goto(BASE + '/index.php')
    page.fill('input[name="login_name"]', LOGIN)
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_load_state('load')
    if 'login_name' in page.content():
        raise SystemExit('::error::connexion impossible')


def targets(page):
    names = sorted(n for n in os.listdir(FRONT) if n.endswith('.php') and not n.endswith(SKIP_SUFFIXES))
    only = [n for n in os.environ.get('A11Y_PAGES', '').split(',') if n]
    if only:
        names = [n for n in names if n in only]
    for name in names:
        yield name, BASE + '/plugins/grcmanager/front/' + name
        listing = name.replace('.form.php', '.php')
        if os.environ.get('A11Y_RECORDS') != '1' or listing == name or not os.path.exists(os.path.join(FRONT, listing)):
            continue
        page.goto(BASE + '/plugins/grcmanager/front/' + listing, wait_until='load')
        href = page.evaluate("""(name) => [...document.querySelectorAll('a[href*="/' + name + '?id="]')]
          .map(e => e.getAttribute('href')).find(h => /[?&]id=[1-9]/.test(h)) || ''""", name)
        match = re.search(r'[?&]id=(\d+)', href)
        if match:
            yield name + '@fiche', BASE + '/plugins/grcmanager/front/%s?id=%s' % (name, match.group(1))


def check(page, label, url):
    """Nombre de défauts de la page, ou None si elle ne répond pas par une page HTML."""
    page.set_viewport_size({'width': 1440, 'height': 1000})
    try:
        response = page.goto(url, wait_until='load')
    except Exception:  # téléchargement
        return None
    if not response or response.status not in (200, 422) or 'text/html' not in response.headers.get('content-type', ''):
        return None
    if '/front/' not in page.url:
        return None
    try:
        page.wait_for_load_state('networkidle', timeout=4000)
    except Exception:
        pass
    problems = []
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 900})
        page.wait_for_timeout(450)
        result = page.evaluate(OVERFLOW, CORE)
        if result['scroll'] > 1 and result['found']:
            problems.append('%d px : défilement horizontal de %d px, %s' % (width, result['scroll'], ' ; '.join(result['found'])))
        blocked = page.evaluate(SCROLLERS, CORE)
        if blocked:
            problems.append('%d px : cadre défilant hors du clavier, %s' % (width, ' ; '.join(blocked)))
    page.set_viewport_size({'width': 1440, 'height': 1000})
    # Comme un clic sur le bouton d'envoi : le navigateur signale chaque champ refusé, sans rien envoyer.
    page.evaluate("""() => document.querySelectorAll('form').forEach((f) => { if (!f.noValidate) f.checkValidity(); })""")
    page.wait_for_timeout(100)
    errors = page.evaluate(ERRORS, CORE)
    # Pages publiques : pas de script du plugin, le serveur relie lui-même ses messages aux champs.
    if errors['bad'] and page.evaluate('() => !!window.GrcManagerA11y'):
        problems.append("erreur non reliée à son champ : %s" % ', '.join(errors['bad'][:8]))
    hints = page.evaluate(HINTS, CORE)
    print('A11Y-REFLOW %s : %d défaut(s), %d champ(s) obligatoire(s) vides, aides %d dont %d non reliée(s)' % (
        label, len(problems), errors['tested'], hints[0], hints[1]), flush=True)
    for problem in problems:
        print('  - ' + problem, flush=True)
    return len(problems)


def main():
    total = pages = 0
    with sync_playwright() as p:
        browser = p.chromium.launch()
        context = browser.new_context()
        page = context.new_page()
        page.set_default_timeout(60000)
        login(page)
        for label, url in targets(page):
            count = check(page, label, url)
            if count is not None:
                pages += 1
                total += count
        # Pages publiques : sans session, sans script du plugin.
        public = browser.new_context().new_page()
        for url in [u for u in os.environ.get('A11Y_URLS', '').split('|') if u]:
            count = check(public, re.sub(r'\?.*', '', url.rsplit('/', 1)[-1]) + ' (public)', BASE + url)
            if count is not None:
                pages += 1
                total += count
        browser.close()
    print('%d page(s) vérifiée(s), %d défaut(s)' % (pages, total))
    return 1 if total else 0


if __name__ == '__main__':
    sys.exit(main())
