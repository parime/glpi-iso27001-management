"""Parcours au clavier seul des écrans des cinq parcours clés de l'issue #663 (WCAG 2.1.1, 2.1.2, 2.4.3,
2.4.7 et 4.1.2 ; RGAA 7.3, 10.7 et 12.8).

Le script ouvre chaque écran, puis appuie sur Tab jusqu'à revenir au début de la page (ou jusqu'à
une limite). Pour chaque élément atteint, il vérifie, dans le contenu propre au plugin (hors en-tête,
menu latéral et composants du cœur de GLPI) :
- que l'élément est visible à l'écran quand il a le focus (pas de focus perdu sur un élément caché) ;
- qu'un indicateur de focus est visible : contour, ombre, bordure ou fond différents de l'état sans
  focus ;
- qu'il a un nom accessible (texte, aria-label, aria-labelledby, title ou libellé associé).
Il vérifie aussi que le focus ne reste pas bloqué sur un élément (piège au clavier) et que le bouton
d'action principal de l'écran est atteint.

Ce contrôle ne remplace pas un test avec un lecteur d'écran réel (NVDA) : il en couvre la partie
mesurable sans personne.

Usage : python3 a11y-keyboard.py <url GLPI> [identifiant] [mot de passe]
Variable A11Y_PAGES=a.php,b.form.php : n'ouvre que ces écrans.
Sortie : une ligne par défaut, puis un résumé ; code de retour 1 si un défaut est trouvé.
"""
import os
import re
import sys

from playwright.sync_api import sync_playwright

BASE = sys.argv[1].rstrip('/') if len(sys.argv) > 1 else 'http://localhost'
LOGIN = sys.argv[2] if len(sys.argv) > 2 else 'glpi'
PASSWORD = sys.argv[3] if len(sys.argv) > 3 else 'glpi'
MAX_TABS = 400

# Écran, et sélecteur du bouton d'action principal qui doit être atteint au clavier (None : pas
# d'action attendue sur cet écran). Les formulaires « .form.php » sans paramètre sont des créations ;
# « @fiche » ouvre la première fiche existante, trouvée depuis la liste.
SCREENS = [
    # Déclarer un incident de sécurité.
    ('securityincident.php', None),
    ('securityincident.form.php', 'button[name="add"]'),
    # Coter un risque.
    ('risk.php', None),
    ('risk.form.php@fiche', 'button[name="update"]'),
    # Valider une mesure de la SoA.
    ('soaapproval.php', None),
    ('control.form.php@fiche', 'button[name="update"]'),
    # Répondre à une demande de preuve.
    ('auditevidencerequest.mine.php', None),
    # Approuver une politique.
    ('policyapproval.php', None),
    ('continuityplanapproval.php', None),
    ('policy.form.php@fiche', 'button[name="update"]'),
]

# Contenu du cœur de GLPI : exclu des vérifications (comme dans a11y-check.py).
CORE = ('header, aside, .navbar, .search-pager, .select2-container, .flatpickr-calendar, .debug-card, '
        '.toast-container, #tabspanel, [id^="tabspanel-select"], .tox, .tox-tinymce, [id^="comment_link_"], '
        '.search-card, .fileupload, [data-testid^="file-upload"], .search-pager')

PROBE = """(core) => {
  const el = document.activeElement;
  if (!el || el === document.body) return null;
  const path = (e) => {
    const parts = [];
    for (let n = e; n && n.nodeType === 1 && parts.length < 4; n = n.parentElement) {
      let p = n.tagName.toLowerCase();
      if (n.id) { p += '#' + n.id; parts.unshift(p); break; }
      if (n.classList.length) p += '.' + [...n.classList].slice(0, 2).join('.');
      parts.unshift(p);
    }
    return parts.join(' > ');
  };
  const style = getComputedStyle(el);
  const rect = el.getBoundingClientRect();
  const visible = rect.width > 1 && rect.height > 1 && style.visibility !== 'hidden'
    && style.opacity !== '0' && rect.bottom > -2 && rect.right > -2;
  let name = (el.getAttribute('aria-label') || '').trim();
  if (!name && el.getAttribute('aria-labelledby')) {
    name = el.getAttribute('aria-labelledby').split(/\\s+/)
      .map(id => (document.getElementById(id) || {}).textContent || '').join(' ').trim();
  }
  if (!name && el.labels && el.labels.length) name = [...el.labels].map(l => l.textContent).join(' ').trim();
  if (!name) name = (el.innerText || el.value || '').trim();
  if (!name) name = (el.getAttribute('title') || el.getAttribute('placeholder') || '').trim();
  if (!name && el.querySelector('img[alt]')) name = el.querySelector('img[alt]').getAttribute('alt').trim();
  const look = (s) => [s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0 ? s.outlineColor + s.outlineWidth : '',
    s.boxShadow, s.borderColor, s.backgroundColor, s.textDecorationLine, s.color].join('|');
  // Numéro propre à chaque élément : deux boutons identiques ne se confondent pas.
  window.__a11yIds = window.__a11yIds || new WeakMap();
  if (!window.__a11yIds.has(el)) {
    window.__a11yNext = (window.__a11yNext || 0) + 1;
    window.__a11yIds.set(el, window.__a11yNext);
  }
  return {
    path: path(el), tag: el.tagName.toLowerCase(), core: !!el.closest(core), visible,
    name: name.slice(0, 60), focused: look(style), id: window.__a11yIds.get(el), key: el.outerHTML.slice(0, 200),
    plugin: !!el.closest('main, #page, .page-body') && !el.closest(core),
    segments: el.tagName === 'INPUT' && ['date', 'datetime-local', 'time', 'month', 'week'].includes(el.type),
  };
}"""

# Apparence, sans focus, de l'élément qui l'avait au pas précédent.
PREVIOUS = """() => { const el = window.__a11yPrev; window.__a11yPrev = document.activeElement;
  if (!el) return null;
  const s = getComputedStyle(el);
  return [s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0 ? s.outlineColor + s.outlineWidth : '',
    s.boxShadow, s.borderColor, s.backgroundColor, s.textDecorationLine, s.color].join('|'); }"""
# Sans transition, le style lu juste après Tab est le style final.
NO_TRANSITION = '*, *::before, *::after { transition: none !important; animation: none !important; }'


def login(page):
    page.goto(BASE + '/index.php')
    page.fill('input[name="login_name"]', LOGIN)
    page.fill('input[type="password"]', PASSWORD)
    page.click('button[type="submit"]')
    page.wait_for_load_state('load')
    if 'login_name' in page.content():
        raise SystemExit('::error::connexion impossible')


def first_record(page, name):
    listing = name.replace('.form.php', '.php')
    page.goto(BASE + '/plugins/grcmanager/front/' + listing, wait_until='load')
    href = page.evaluate("""(name) => [...document.querySelectorAll('a[href*="/' + name + '?id="]')]
      .map(e => e.getAttribute('href')).find(h => /[?&]id=[1-9]/.test(h)) || null""", name)
    match = re.search(r'[?&]id=(\d+)', href or '')
    return match.group(1) if match else None


def walk(page, url, action):
    problems, seen, order, reached = [], set(), [], action is None
    page.goto(url, wait_until='load')
    try:
        page.wait_for_load_state('networkidle', timeout=5000)
    except Exception:
        pass
    page.add_style_tag(content=NO_TRANSITION)
    page.evaluate("() => { document.activeElement && document.activeElement.blur(); window.scrollTo(0, 0); }")
    last, stuck, pending = None, 0, None
    for _ in range(MAX_TABS):
        page.keyboard.press('Tab')
        info = page.evaluate(PROBE, CORE)
        before = page.evaluate(PREVIOUS)
        moved = info is None or pending is None or info['id'] != pending['id']
        if moved:
            if pending is not None and before == pending['focused']:
                problems.append(('aucun indicateur de focus visible', pending))
            pending = None
        if info is None:
            if order:
                break
            continue
        if action and not reached:
            reached = page.evaluate('(sel) => document.activeElement.matches(sel)', action)
        if info['id'] == last:
            # Tab ne déplace plus le focus : piège, sauf dans un composant du cœur (éditeur TinyMCE
            # dans une iframe, où Tab avance à l'intérieur du cadre). Dans un champ de date ou
            # d'heure, Tab passe d'abord d'une partie à l'autre (jour, mois, année, heure...).
            stuck += 1
            if stuck >= (15 if info['core'] else 8 if info['segments'] else 3):
                if not info['core']:
                    problems.append(('piège au clavier', info))
                break
            continue
        stuck = 0
        last = info['id']
        if info['id'] in seen:
            break
        seen.add(info['id'])
        order.append(info)
        if info['core'] or not info['plugin']:
            continue
        if not info['visible']:
            problems.append(('focus sur un élément invisible', info))
            continue
        if not info['name']:
            problems.append(('élément sans nom accessible', info))
        pending = info
    if action and not reached:
        problems.append(('action principale non atteinte au clavier', {'path': action, 'key': ''}))
    return problems, len(order)


def main():
    only = [n for n in os.environ.get('A11Y_PAGES', '').split(',') if n]
    total = 0
    with sync_playwright() as p:
        browser = p.chromium.launch()
        context = browser.new_context(viewport={'width': 1440, 'height': 1000})
        page = context.new_page()
        page.set_default_timeout(60000)
        login(page)
        for screen, action in SCREENS:
            name, _, mode = screen.partition('@')
            if only and name not in only:
                continue
            url = BASE + '/plugins/grcmanager/front/' + name
            if mode == 'fiche':
                rid = first_record(page, name)
                if rid is None:
                    print('A11Y-KEYBOARD %s : aucune fiche à ouvrir, écran ignoré' % name)
                    continue
                url += '?id=' + rid
            problems, count = walk(page, url, action)
            total += len(problems)
            print('A11Y-KEYBOARD %s : %d éléments atteints, %d défaut(s)' % (screen, count, len(problems)))
            for kind, info in problems:
                print('  - %s : %s %s' % (kind, info['path'], info['key'][:120]))
        browser.close()
    print('%d défaut(s) au clavier' % total)
    return 1 if total else 0


if __name__ == '__main__':
    sys.exit(main())
