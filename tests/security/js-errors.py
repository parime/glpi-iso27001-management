"""Erreurs JavaScript de bout en bout (issue #978).

Ouvre dans un vrai navigateur (Chromium, Playwright) la page d'accueil de GLPI et chaque page de
front/ du plugin, en super-admin, et relève :
- les erreurs JavaScript non interceptées (événement « pageerror », par exemple
  « Maximum call stack size exceeded ») ;
- les boîtes de dialogue ouvertes par la page (« alert ») : après `setup.php xss`, une charge
  piégée exécutée au lieu d'être échappée en ouvre une ;
- issue #1076 (accessibilité) : le nombre de titres h1 de chaque page servie (200, HTML, mise en page
  de GLPI), qui doit être exactement un (Menu::header() ou Menu::pageTitle(), ou l'en-tête des fiches
  de GLPI), une fois les onglets chargés en AJAX.

Une erreur n'est retenue que si elle revient à une seconde visite de la page : une erreur isolée,
due à une page quittée en plein chargement sur une machine lente, est signalée en avertissement.

Le journal donne le code HTTP obtenu pour chaque page et le nombre de pages par code : une page que le
jeu de données ne sert plus se voit d'une exécution à l'autre.

Usage : python3 js-errors.py <url GLPI> <dossier front/ du plugin> [identifiant] [mot de passe]
Variable : BROWSER_SHARD=i/n n'ouvre que la tranche i sur n (tranches lancées en parallèle par la CI).
"""
import glob
import os
import sys

from playwright.sync_api import sync_playwright

BASE = sys.argv[1].rstrip('/')
FRONT = sys.argv[2]
LOGIN = sys.argv[3] if len(sys.argv) > 3 else 'glpi'
PASSWORD = sys.argv[4] if len(sys.argv) > 4 else 'glpi'

PAGES = ['front/central.php'] + [
    'plugins/grcmanager/front/' + os.path.basename(f) for f in sorted(glob.glob(os.path.join(FRONT, '*.php')))
]
# Une page sur n, à partir de la i-ième : les n tranches réunies couvrent toutes les pages, une seule fois.
SHARD, SHARDS = (int(v) for v in os.environ.get('BROWSER_SHARD', '1/1').split('/'))
PAGES = PAGES[SHARD - 1::SHARDS]
STATUSES = {}


# Issue #1076 : titres h1 de la page, s'il s'agit d'une page HTML du plugin servie dans la mise en page
# de GLPI (pas après une redirection vers une page du cœur).
H1_COUNT = """() => document.querySelector('main#page') === null
  || window.location.pathname.indexOf('/plugins/grcmanager/') === -1 ? -1
  : document.querySelectorAll('h1').length"""


def h1_count(page):
    """Titres h1 de la page ; -1 hors mise en page de GLPI ou page quittée pendant l'évaluation."""
    try:
        return page.evaluate(H1_COUNT)
    except Exception:
        return -1


def visit(page, url, found, headings=None):
    """Ouvre la page et laisse ses scripts et ses appels AJAX se terminer (2 s au plus)."""
    found.clear()
    try:
        resp = page.goto(BASE + '/' + url, wait_until='load')
    except Exception as exc:  # téléchargement direct (PDF, CSV) : aucune page à vérifier
        if 'Download is starting' not in str(exc):
            found.append('navigation : ' + str(exc).splitlines()[0][:200])
        STATUSES.setdefault(url, 'téléchargement' if 'Download is starting' in str(exc) else 'échec')
        return list(found)
    STATUSES.setdefault(url, str(resp.status) if resp else 'aucun')
    try:
        page.wait_for_load_state('networkidle', timeout=2000)
    except Exception:
        pass
    html = resp is not None and resp.status == 200 and 'text/html' in (resp.headers.get('content-type') or '')
    if headings is not None and html:
        count = h1_count(page)
        if count not in (-1, 1):
            # Onglets chargés en AJAX : le script commun retire le h1 en double ou pose celui qui
            # manque (grcmanager-a11y.js), 1,5 s après la dernière modification de la page.
            page.wait_for_timeout(2500)
            count = h1_count(page)
        if count not in (-1, 1):
            headings.append("%s : %d titre(s) h1 au lieu d'un seul (Menu::header(), Menu::pageTitle(), grcmanager-a11y.js)"
                            % (url, count))
    return list(found)


def main():
    failures, warnings = [], []
    with sync_playwright() as p:
        browser = p.chromium.launch()
        context = browser.new_context(viewport={'width': 1440, 'height': 1000})
        page = context.new_page()
        page.set_default_timeout(60000)
        page.goto(BASE + '/index.php')
        page.fill('input[name="login_name"]', LOGIN)
        page.fill('input[type="password"]', PASSWORD)
        page.click('button[type="submit"]')
        page.wait_for_load_state('load')
        if 'login_name' in page.content():
            print('::error::connexion impossible')
            return 1

        found = []
        page.on('pageerror', lambda e: found.append('erreur JS : ' + str(e)[:300]))

        def on_dialog(dialog):
            found.append('boîte de dialogue « %s » : %s' % (dialog.type, dialog.message[:200]))
            dialog.dismiss()

        page.on('dialog', on_dialog)

        headings = []
        for url in PAGES:
            first = visit(page, url, found, headings if url.startswith('plugins/') else None)
            if not first:
                continue
            again = visit(page, url, found)
            if again:
                failures += ['%s : %s' % (url, msg) for msg in sorted(set(first + again))]
            else:
                warnings += ['%s : %s (une seule fois sur deux visites)' % (url, msg) for msg in sorted(set(first))]
            print('%s : %d erreur(s) puis %d a la seconde visite' % (url, len(first), len(again)), flush=True)
        browser.close()

    failures += headings
    for msg in warnings:
        print('::warning::' + msg)
    for msg in failures:
        print('::error::' + msg)
    print('::group::Code HTTP de chaque page')
    for url in PAGES:
        print('PAGE %s %s' % (STATUSES.get(url), url))
    print('::endgroup::')
    codes = sorted(STATUSES.values())
    print('Pages par code HTTP : ' + ', '.join('%s = %d' % (c, codes.count(c)) for c in sorted(set(codes))))
    print('%d pages ouvertes, %d erreur(s), %d avertissement(s)' % (len(PAGES), len(failures), len(warnings)))
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
