"""Audit d'accessibilité complet des pages du plugin, niveau AA du RGAA 4.1 et des WCAG 2.2 (issue #663).

Contrairement à a11y-check.py (contrôle de non-régression sur les règles déjà corrigées), cet audit
lance toutes les règles axe-core des WCAG 2.0, 2.1 et 2.2 (A et AA) et les bonnes pratiques sur toutes
les pages de front/ qui répondent par une page HTML, et compte les nœuds en défaut par page et par
règle. Les éléments propres à GLPI (en-tête, menu, pagination, listes déroulantes select2, champs de
date, etc.) sont exclus, comme dans a11y-check.py : ils ne se corrigent pas dans le plugin.

Résultat : un fichier JSON {page: {règle: {impact, nodes, exemples}}} et un résumé en Markdown
(violations par règle, puis pages les plus touchées), à joindre à l'issue.

Usage : python3 a11y-audit.py <url GLPI> <dossier front/> <fichier JSON> <fichier Markdown>
        [thème] [identifiant] [mot de passe]
        python3 a11y-audit.py --report <fichier Markdown> <fichier JSON>...  (fusion de tranches)
Variable A11Y_SHARD=i/n : n'audite que la tranche i (de 1 à n) des pages, pour lancer n navigateurs
en parallèle ; les fichiers JSON des tranches se fusionnent ensuite avec --report.
Variable A11Y_PAGES=a.php,b.php : n'audite que ces pages (vérification d'un correctif).
"""
import hashlib
import json
import os
import sys
import urllib.request

from playwright.sync_api import sync_playwright

REPORT = len(sys.argv) > 1 and sys.argv[1] == '--report'
ARGS = sys.argv[1:] if not REPORT else ['', '', '', '']
BASE = ARGS[0].rstrip('/')
FRONT = ARGS[1]
OUT_JSON = ARGS[2]
OUT_MD = ARGS[3]
THEME = ARGS[4] if len(ARGS) > 4 else 'default'
LOGIN = ARGS[5] if len(ARGS) > 5 else 'glpi'
PASSWORD = ARGS[6] if len(ARGS) > 6 else 'glpi'

# Même version et même empreinte que a11y-check.py.
AXE_URL = 'https://cdnjs.cloudflare.com/ajax/libs/axe-core/4.10.2/axe.min.js'
AXE_SHA256 = 'b511cd9dec01c76f4b2ad1723b66b6db37d4c2eb4ed199076e1829d9ee7b75e3'
TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']

# Éléments de GLPI exclus (liste de a11y-check.py).
CORE = [
    'header', 'aside', '.navbar', '.search-pager', '.select2-container', '.flatpickr-calendar',
    '.flatpickr-input', '.debug-card', '[id^="comment_link_"]', '.dashboard .toolbar', '.glpi-badge',
    '.dashboard .main-label', 'input.input.form-control:not([name])',
    '.alert:has(.disable-dashboard-demo)', '.alert:has(.disable-dashboard-demo) > *',
]
# Pages d'action, de téléchargement ou de service : pas de page HTML à auditer.
SKIP_SUFFIXES = ('.download.php', '.export.php', '.pdf.php', '.json.php', '.ajax.php')
IMPACTS = ['critical', 'serious', 'moderate', 'minor']

RUN = """async ([core, tags]) => {
  const r = await axe.run({exclude: core.map(s => [s])}, {
    runOnly: {type: 'tag', values: tags}, resultTypes: ['violations']});
  return r.violations.map(v => ({id: v.id, impact: v.impact, count: v.nodes.length,
    examples: v.nodes.slice(0, 3).map(n => n.target.join(' ').slice(0, 120))}));
}"""


def axe_source():
    with urllib.request.urlopen(AXE_URL, timeout=60) as resp:
        data = resp.read()
    if hashlib.sha256(data).hexdigest() != AXE_SHA256:
        raise SystemExit('::error::empreinte inattendue pour ' + AXE_URL)
    return data.decode('utf-8')


def pages():
    # Formulaires : la page de création seule (sans identifiant), comme un utilisateur qui clique « Ajouter ».
    names = sorted(n for n in os.listdir(FRONT) if n.endswith('.php') and not n.endswith(SKIP_SUFFIXES))
    only = [n for n in os.environ.get('A11Y_PAGES', '').split(',') if n]
    if only:
        names = [n for n in names if n in only]
    shard, _, count = os.environ.get('A11Y_SHARD', '1/1').partition('/')
    return names[int(shard) - 1::int(count or 1)]


def audit():
    axe = axe_source()
    results, skipped = {}, {}
    with sync_playwright() as p:
        browser = p.chromium.launch()
        # Certaines réponses (aperçus de documents) ont leur propre CSP sans script : axe doit pouvoir s'injecter.
        context = browser.new_context(viewport={'width': 1440, 'height': 1000}, bypass_csp=True)
        page = context.new_page()
        page.set_default_timeout(60000)
        page.goto(BASE + '/index.php')
        page.fill('input[name="login_name"]', LOGIN)
        page.fill('input[type="password"]', PASSWORD)
        page.click('button[type="submit"]')
        page.wait_for_load_state('load')
        if 'login_name' in page.content():
            raise SystemExit('::error::connexion impossible')
        for name in pages():
            try:
                resp = page.goto(BASE + '/plugins/grcmanager/front/' + name, wait_until='load')
            except Exception as exc:  # téléchargement déclenché, page interrompue
                skipped[name] = type(exc).__name__
                continue
            try:
                page.wait_for_load_state('networkidle', timeout=5000)
            except Exception:
                pass
            ctype = (resp.headers.get('content-type', '') if resp else '')
            if not resp or resp.status != 200 or 'text/html' not in ctype or '/front/' + name not in page.url:
                skipped[name] = resp.status if resp else 'absente'
                continue
            try:
                page.add_script_tag(content=axe)
                found = page.evaluate(RUN, [CORE, TAGS])
            except Exception as exc:
                skipped[name] = type(exc).__name__
                continue
            results[name] = {
                v['id']: {'impact': v['impact'], 'nodes': v['count'], 'examples': v['examples']} for v in found
            }
        browser.close()
    return results, skipped


def markdown(results, skipped, theme):
    rules = {}
    for name, found in results.items():
        for rule, v in found.items():
            r = rules.setdefault(rule, {'impact': v['impact'], 'pages': 0, 'nodes': 0})
            r['pages'] += 1
            r['nodes'] += v['nodes']
    order = sorted(rules.items(), key=lambda kv: (IMPACTS.index(kv[1]['impact'] or 'minor'), -kv[1]['nodes']))
    lines = [
        '### Thème %s : %d pages auditées, %d sans page HTML' % (theme, len(results), len(skipped)),
        '',
        '| Gravité | Règle | Pages | Nœuds |',
        '|---|---|---|---|',
    ]
    lines += ['| %s | `%s` | %d | %d |' % (v['impact'], k, v['pages'], v['nodes']) for k, v in order]
    lines += ['', '| Page | critical | serious | moderate | minor | Règles |', '|---|---|---|---|---|---|']
    worst = sorted(results.items(), key=lambda kv: (
        -sum(v['nodes'] for v in kv[1].values() if v['impact'] in ('critical', 'serious')),
        -sum(v['nodes'] for v in kv[1].values())))
    for name, found in worst:
        if not found:
            continue
        per = {i: sum(v['nodes'] for v in found.values() if v['impact'] == i) for i in IMPACTS}
        lines.append('| %s | %d | %d | %d | %d | %s |' % (
            name, per['critical'], per['serious'], per['moderate'], per['minor'],
            ', '.join('`%s`' % r for r in sorted(found))))
    clean = sorted(n for n, f in results.items() if not f)
    lines += ['', 'Pages sans aucune violation (%d) : %s' % (len(clean), ', '.join(clean) or 'aucune')]
    reasons = {}
    for name, why in sorted(skipped.items()):
        reasons.setdefault(str(why), []).append(name)
    lines += ['', 'Pages non auditées (pas de page HTML pour ce compte, sans paramètre) :']
    lines += ['- %s (%d) : %s' % (why, len(names), ', '.join(names)) for why, names in sorted(reasons.items())]
    return '\n'.join(lines) + '\n'


def report():
    results, skipped, theme = {}, {}, 'default'
    for path in sys.argv[3:]:
        with open(path, encoding='utf-8') as fh:
            data = json.load(fh)
        results.update(data['pages'])
        skipped.update(data['skipped'])
        theme = data['theme']
    with open(sys.argv[2], 'w', encoding='utf-8') as fh:
        fh.write(markdown(results, skipped, theme))
    return 0


def main():
    if REPORT:
        return report()
    results, skipped = audit()
    with open(OUT_JSON, 'w', encoding='utf-8') as fh:
        json.dump({'theme': THEME, 'pages': results, 'skipped': skipped}, fh, ensure_ascii=False, indent=1,
                  sort_keys=True)
    with open(OUT_MD, 'w', encoding='utf-8') as fh:
        fh.write(markdown(results, skipped, THEME))
    total = sum(v['nodes'] for f in results.values() for v in f.values())
    print('%d pages auditées, %d ignorées, %d nœuds en défaut (thème %s)' % (len(results), len(skipped), total, THEME))
    return 0


if __name__ == '__main__':
    sys.exit(main())
