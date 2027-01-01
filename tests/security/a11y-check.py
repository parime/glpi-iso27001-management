"""Accessibilité de bout en bout, niveau AA du RGAA 4.1 et des WCAG 2.2 (issue #663).

Ouvre dans Chromium (Playwright) un échantillon de pages clés du plugin et y lance axe-core. Le test
échoue sur toute violation « serious » ou « critical » des règles déjà corrigées par les lots de
l'issue #663, pour qu'elles ne reviennent pas :
- contraste (WCAG 1.4.3) des badges du plugin et du titre de l'encadré « À quoi sert cette page ? » ;
- barres de progression sans nom, attributs ARIA interdits ou invalides, champs sans libellé,
  onglets et panneaux mal reliés, boutons et images sans nom, en-têtes de tableau vides.
Les éléments propres à GLPI (en-tête, menu latéral, pagination des listes, listes déroulantes
select2, champs de date, barre d'outils des tableaux de bord) sont exclus : ils ne se corrigent pas dans le plugin.

Issue #1076 : chaque page a exactement un titre h1 (Menu::header()), et, en thème sombre, le contraste
est aussi vérifié sur les textes secondaires, en-têtes de tableau, boutons, liens et barres d'onglets
des rubriques (règles de la section 6 de public/css/grcmanager-a11y.css).

Issue #1071 : sur les pages de la rubrique « Audits et amélioration », le contraste est vérifié sur tout
le contenu du plugin (classe grcmanager-audits), et l'ordre des titres (heading-order) y est contrôlé.
Issue #1069 : sur les pages de la rubrique « Risques », le contraste est vérifié sur tout le contenu
du plugin (classe grcmanager-risks), et l'ordre des titres (heading-order) y est contrôlé.
Issue #1073 : sur les pages de la rubrique « Personnes et accès », le contraste est vérifié sur tout
le contenu du plugin (repère grcmanager-people), et l'ordre des titres (heading-order) y est contrôlé.
Issue #1075 : sur les pages de la rubrique « Assistance : incidents de sécurité et crise », le contraste
est vérifié sur tout le contenu du plugin (repère grcmanager-assistance), et l'ordre des titres
(heading-order) y est contrôlé hors formulaires génériques.
Issue #1068 : sur les pages de la rubrique « Gouvernance » (classe grcmanager-governance), le contraste
est vérifié sur tout le contenu des cartes et sur tous les boutons.
Issue #1067 : sur les pages de « Mon espace », le contraste est vérifié sur tout le contenu des cartes.

Issue #1066 : sur les pages de la rubrique « Pilotage » (et le journal d'audit des incidents), le
contraste est vérifié sur tout le contenu du plugin (repère grcmanager-pilotage), et l'ordre des titres
(heading-order) y est contrôlé hors formulaires génériques.

Un lot qui corrige une nouvelle règle l'ajoute à RULES ; une nouvelle page clé, à PAGES.

Issue #663, cliquet : sur chaque page, toutes les règles axe-core des WCAG 2.0, 2.1 et 2.2 (A et AA) et
les bonnes pratiques sont aussi lancées, hors éléments de GLPI (CORE). Chaque couple (page, règle) en
défaut doit figurer dans tests/security/a11y-baseline.json pour le thème : une violation d'une règle
nouvelle sur une page échoue, quelle que soit sa gravité. Le cliquet compte des couples et non des
nœuds, qui varient avec les données. Un couple qui ne se produit pas est signalé : s'il ne se produit
plus ni sous GLPI 11 ni sous GLPI 12, retirez-le du fichier pour que le plafond baisse. Sans entrée pour le thème dans le fichier, les couples observés
sont seulement affichés (ligne A11Y-BASELINE), pour constituer le fichier. Le fichier réunit les
couples observés sous GLPI 11 et sous GLPI 12 : le même contrôle tourne sur les deux.

Usage : python3 a11y-check.py <url GLPI> <nom du thème> [identifiant] [mot de passe]
"""
import hashlib
import json
import os
import sys
import urllib.request

from playwright.sync_api import sync_playwright

BASE = sys.argv[1].rstrip('/')
THEME = sys.argv[2] if len(sys.argv) > 2 else 'clair'
LOGIN = sys.argv[3] if len(sys.argv) > 3 else 'glpi'
PASSWORD = sys.argv[4] if len(sys.argv) > 4 else 'glpi'

# axe-core épinglé par version et empreinte SHA-256.
AXE_URL = 'https://cdnjs.cloudflare.com/ajax/libs/axe-core/4.10.2/axe.min.js'
AXE_SHA256 = 'b511cd9dec01c76f4b2ad1723b66b6db37d4c2eb4ed199076e1829d9ee7b75e3'

PAGES = [
    'dashboard.php', 'myspace.php', 'risk.php', 'control.php', 'control.csv.php', 'soascoping.php',
    'frameworkassessment.php', 'recyfrequirement.php', 'acnrequirement.php', 'referentiels.php',
    'auditprogramme.php', 'auditlog.php', 'physicalsecurity.php', 'policycoverage.php',
    'diskencryption.php',
    # Issue #1068 : rubrique « Gouvernance ».
    'responsibilityactivity.php', 'ismsrequirement.php', 'operatingprocedure.php', 'ismsfunction.php',
    'contextitem.php', 'policytemplate.php', 'delegation.php',
    'auditevidencerequest.mine.php', 'reportedrisk.mine.php',
    # Issue #1071 : rubrique « Audits et amélioration ».
    'complianceaudit.php', 'certificationreadiness.php', 'certificationsampling.php', 'auditcoverage.php',
    'certificationfinding.php', 'gapstock.php', 'evidencepack.php', 'audit.php', 'nonconformity.php',
]

# Issue #1071 : pages où l'ordre des titres est aussi contrôlé (règle « moderate » pour axe-core).
HEADING_PAGES = [
    'auditprogramme.php', 'complianceaudit.php', 'certificationreadiness.php', 'certificationsampling.php',
    'auditcoverage.php', 'certificationfinding.php', 'gapstock.php', 'evidencepack.php',
]

# Règles structurelles corrigées (toutes les gravités « serious » et « critical » de ces règles).
RULES = [
    'aria-progressbar-name', 'aria-prohibited-attr', 'aria-valid-attr', 'aria-valid-attr-value',
    'aria-required-children', 'aria-required-parent', 'aria-required-attr', 'button-name',
    'image-alt', 'label', 'duplicate-id-aria', 'nested-interactive',
]

# Éléments de GLPI exclus de l'analyse (barre d'outils des tableaux de bord comprise ; badges et
# titres des cartes des tableaux de bord et des listes du cœur pour le contraste ; notifications
# « toast » de GLPI, dont l'en-tête manque de contraste et qui sont hors des repères de page).
CORE = [
    'header', 'aside', '.navbar', '.search-pager', '.select2-container', '.flatpickr-calendar',
    '.flatpickr-input', '.debug-card', '[id^="comment_link_"]', '.dashboard .toolbar', '.glpi-badge',
    '.dashboard .main-label', '.toast-container',
]
# Contraste : badges du plugin et encadré d'aide, où qu'ils soient dans la page.
# Issue #1067 : rubrique « Mon espace », tout le contenu des cartes (lignes en retard comprises).
CONTRAST_SCOPE = [
    '.badge', '.grcmanager-page-help-toggle', '#grc-myspace', '#grc-myspace-empty', '#grc-myspace-delegations',
    '#grc-personal-digest', '#grc-reportedrisk-form', '#grc-reportedrisk-mine', '.grc-evreq-mine',
    '#grc-evreq-mine-done',
    # Issue #1068 : rubrique « Gouvernance », cartes et boutons.
    'main#page:has(.grcmanager-governance) .card', 'main#page:has(.grcmanager-governance) .btn',
]
# Issue #1071 : tout le contenu des pages de la rubrique « Audits et amélioration ».
CONTRAST_SCOPE += ['.grcmanager-audits']
# Issue #1076 : en thème sombre, aussi les éléments que la palette de GLPI rend trop pâles.
DARK_SCOPE = [
    'main#page .text-secondary', 'main#page .text-muted', 'main#page .form-text', 'main#page .form-hint',
    'main#page .table > thead th', 'main#page .btn', 'main#page a', '.grcmanager-section-nav',
    '.grcmanager-section-subnav',
]

# Issue #1066 : rubrique « Pilotage » (tableau de bord et sa vue par périmètre, score de maturité,
# campagnes de maturité, contrôles de cohérence, préparation à la certification) et journal d'audit
# des incidents, plus le formulaire de création d'une campagne, ajoutés en fin de PAGES.
PILOTAGE_PAGES = [
    'dashboard.php', 'dashboard.php?view=perimeters', 'maturity.php', 'maturitycampaign.php',
    'consistencycheck.php', 'certificationreadiness.php', 'auditlog.php',
]
PAGES += [page for page in PILOTAGE_PAGES + ['maturitycampaign.form.php'] if page not in PAGES]
# Contraste sur tout le contenu de ces pages (hors listes de GLPI).
CONTRAST_SCOPE += ['main#page:has(.grcmanager-pilotage) :is(.container-fluid, .card, .alert):not(.search-card, .search-card *)']
# Ordre des titres (règle « moderate » pour axe-core) : pas sur les formulaires génériques, dont l'en-tête
# et les titres de section viennent du cœur de GLPI 11.
HEADING_PAGES = globals().get('HEADING_PAGES', [])
HEADING_PAGES += PILOTAGE_PAGES
# GLPI 11 : champ de date visible créé par flatpickr (sans nom ni libellé), élément du cœur.
CORE += ['input.input.form-control:not([name])']
# Bandeau « données de démonstration » des tableaux de bord de GLPI (titre h4, bouton « info ») ; son
# contenu aussi, l'encadré lui-même étant dans le périmètre du contraste ci-dessus.
CORE += ['.alert:has(.disable-dashboard-demo)', '.alert:has(.disable-dashboard-demo) > *']

# Issue #1072 : rubrique « Réglementaire et vie privée » (registres, calendrier de conformité, transferts
# et formulaires de création), ajoutée en fin de PAGES. Le contraste y est vérifié sur tout le contenu
# du plugin (classe grcmanager-regpriv, et cartes des formulaires génériques qui la portent), et
# l'ordre des titres (heading-order, règle « moderate » pour axe-core) y est contrôlé.
REGPRIV_PAGES = [
    'officialcontact.php', 'processingactivity.php', 'complianceobligation.php', 'databreach.php',
    'datasubjectrequest.php', 'breachexposure.php', 'complianceevent.php', 'compliancecalendar.php',
    'transferassessment.php', 'subprocessor.php', 'processingactivity.form.php', 'datasubjectrequest.form.php',
    'databreach.form.php', 'complianceobligation.form.php', 'complianceevent.form.php',
    'transferassessment.form.php', 'subprocessor.form.php',
]
PAGES += REGPRIV_PAGES
CONTRAST_SCOPE += ['.grcmanager-regpriv', 'main#page:has(.grcmanager-regpriv) .card-body']
# Champ de date flatpickr de GLPI 11 : déjà exclu ci-dessus (CORE, #1066).
# Ordre des titres : pas sur les formulaires génériques, dont l'en-tête (h3) et les sections
# (fields.smallTitle, toujours h4) viennent du cœur de GLPI 11 ; ni sur les titres d'alerte h4 du cœur.
HEADING_PAGES_1072 = [n for n in REGPRIV_PAGES if not n.endswith('.form.php')]
HEADINGS_RUN = """async (core) => {
  const r = await axe.run({exclude: core.concat(['h4.alert-title']).map(s => [s])}, {
    runOnly: {type: 'rule', values: ['heading-order']}, resultTypes: ['violations']});
  return r.violations.map(v => ({id: v.id, impact: v.impact, nodes: v.nodes.slice(0, 5).map(n => n.target.join(' ') + ' : ' + n.html.slice(0, 160))}));
}"""

# Issue #1070 : rubrique « Mesures et SoA ». Pages de la rubrique en plus, contraste vérifié sur tout
# le contenu marqué grcmanager-controls (boutons compris, en clair comme en sombre) et taille des
# cibles (WCAG 2.5.8) dans ce même contenu.
PAGES += [
    'doraregister.php', 'controltest.php', 'evidence.php', 'controlblocker.php', 'coveragerule.php',
    'soaapproval.php', 'customframework.php',
]
CONTRAST_SCOPE += ['.grcmanager-controls']
SCOPED_RULES = {'target-size': ['.grcmanager-controls']}

# Issue #1069 : rubrique « Risques ». Pages de la rubrique en plus, contraste vérifié sur tout leur
# contenu (classe grcmanager-risks, et tableau de la cartographie) et ordre des titres contrôlé.
PAGES += [
    'riskimport.php', 'reportedrisk.php', 'riskheatmap.php', 'riskappetite.php', 'riskcatalog.php',
    'approvedapplication.php', 'causalgraph.php', 'risktreatmentaction.php', 'waiver.php',
]
HEADING_PAGES += [
    'risk.php', 'riskimport.php', 'reportedrisk.php', 'riskheatmap.php', 'riskappetite.php', 'riskcatalog.php',
    'approvedapplication.php', 'causalgraph.php', 'risktreatmentaction.php', 'waiver.php',
]
CONTRAST_SCOPE += ['.grcmanager-risks', '.grcmanager-heatmap-table']

# Issue #1073 : rubrique « Personnes et accès ». Pages de la rubrique en plus (celles déjà listées par
# une autre rubrique ne sont pas reprises), contraste vérifié sur tout leur contenu (hors listes de
# GLPI) et ordre des titres contrôlé.
PAGES += [page for page in [
    'accessreview.php', 'accessreview.mine.php', 'periodicreview.php', 'accounthygiene.php', 'mfacoverage.php',
    'shareaccess.php', 'adsecurityaudit.php', 'personnelcompliance.php', 'training.php', 'phishingcampaign.php',
    'ismsfunction.php', 'breachexposure.php',
] if page not in PAGES]
CONTRAST_SCOPE += ['main#page:has(.grcmanager-people) :is(.container-fluid, .card, .alert):not(.search-card, .search-card *)']
HEADING_PAGES += [
    'accessreview.mine.php', 'periodicreview.php', 'accounthygiene.php', 'mfacoverage.php', 'shareaccess.php',
    'adsecurityaudit.php', 'personnelcompliance.php', 'phishingcampaign.php', 'ismsfunction.php',
]

# Issue #1074 : rubrique « Parc et sécurité technique » (Parc > Sécurité du parc, import EDR et fiches),
# ajoutée en fin de PAGES par un bloc à part. Le contraste y est vérifié sur tout le contenu de la page
# (repère grcmanager-parc posé sur les gabarits de la rubrique), et l'ordre des titres y est contrôlé.
PARC_PAGES = [
    'assetsecurity.php', 'parkvulnerability.php', 'parkmachines.php', 'softwarewatch.php', 'scannerimport.php',
    'hardwaremodeleol.php', 'patchcompliance.php', 'softwarelicensecompliance.php', 'complianceaudit.php',
    'configcompliance.php', 'cloudsecurity.php', 'endpointcompliance.php', 'logcoverage.php', 'edrcoverage.php',
    'zabbixmonitoring.php', 'uptimekuma.php', 'virtualization.php', 'servermanagement.php', 'backupcoverage.php',
    'maildomainsecurity.php', 'attacksurface.php', 'networkflow.matrix.php', 'networkflow.import.php',
    'securedevelopment.php', 'codesecurity.php', 'productsbom.php', 'securityincidentedrimport.php',
]
PAGES += [page for page in PARC_PAGES if page not in PAGES]
CONTRAST_SCOPE += ['main#page:has(.grcmanager-parc)']
# Pages où l'ordre des titres (heading-order, règle « moderate » pour axe-core) est aussi contrôlé.
# Les formulaires génériques de la rubrique
# (flux réseau, évaluation de sécurité physique, produit du catalogue) n'y sont pas : sous GLPI 11, leur
# en-tête (h3), leurs titres de section et leurs champs de date viennent du cœur de GLPI.
HEADING_PAGES += [page for page in PARC_PAGES + ['diskencryption.php', 'physicalsecurity.php'] if page not in HEADING_PAGES]

# Issue #1075 : rubrique « Assistance : incidents de sécurité et crise » (accueil « Crise et continuité »,
# scénarios, exercices, incidents de sécurité, modèles de messages, programme des tests de reprise,
# procédures de remédiation, état des services) et formulaires de création, ajoutés en fin de PAGES.
ASSISTANCE_PAGES = [
    'crisiscontinuity.php', 'crisisscenario.php', 'crisisexercise.php', 'securityincident.php',
    'crisismessagetemplate.php', 'recoveryprogramme.php', 'playbook.php', 'servicestatus.php',
]
PAGES += [page for page in ASSISTANCE_PAGES + [
    'crisisscenario.form.php', 'crisismessagetemplate.form.php', 'playbook.form.php',
] if page not in PAGES]
# Contraste sur tout le contenu de ces pages (hors listes de GLPI).
CONTRAST_SCOPE += ['main#page:has(.grcmanager-assistance) :is(.container-fluid, .card, .alert):not(.search-card, .search-card *)']
# Ordre des titres (règle « moderate » pour axe-core) : pas sur les formulaires génériques, dont l'en-tête
# et les titres de section viennent du cœur de GLPI 11.
HEADING_PAGES += [page for page in ASSISTANCE_PAGES if page not in HEADING_PAGES]


# Tranche i sur n des pages (BROWSER_SHARD=i/n), lancées en parallèle par la CI : réunies, les tranches
# couvrent toutes les pages, une seule fois.
SHARD, SHARDS = (int(v) for v in os.environ.get('BROWSER_SHARD', '1/1').split('/'))
PAGES = PAGES[SHARD - 1::SHARDS]

BASELINE_FILE = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'a11y-baseline.json')
RATCHET_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']
RATCHET_RUN = """async ([core, tags]) => {
  const r = await axe.run({exclude: core.map(s => [s])}, {
    runOnly: {type: 'tag', values: tags}, resultTypes: ['violations']});
  return r.violations.map(v => ({id: v.id, impact: v.impact,
    nodes: v.nodes.slice(0, 3).map(n => n.target.join(' ') + ' : ' + n.html.slice(0, 160))}));
}"""


def baseline():
    """Couples (page, règle) admis pour le thème, ou None si le fichier n'a pas encore ce thème."""
    try:
        with open(BASELINE_FILE, encoding='utf-8') as fh:
            data = json.load(fh)
    except FileNotFoundError:
        return None
    themes = data.get('themes', {})
    if THEME not in themes:
        return None
    return {page: set(rules) for page, rules in themes[THEME].items()}


def ratchet(observed, allowed, failures):
    """Compare les couples observés au fichier de référence ; renvoie les couples devenus inutiles."""
    if allowed is None:
        print('A11Y-BASELINE %s %s' % (THEME, json.dumps(
            {page: sorted(rules) for page, (rules, _) in sorted(observed.items()) if rules}, sort_keys=True)))
        return []
    for page, (rules, details) in observed.items():
        for rule in sorted(rules - allowed.get(page, set())):
            failures.append('%s : %s (%s) nouvelle violation, absente de a11y-baseline.json %s' % (
                page, rule, details[rule]['impact'], ' | '.join(details[rule]['nodes'])))
    return sorted('%s : %s' % (page, rule) for page, rules in allowed.items() if page in observed
                  for rule in rules - observed[page][0])


def axe_source():
    with urllib.request.urlopen(AXE_URL, timeout=60) as resp:
        data = resp.read()
    if hashlib.sha256(data).hexdigest() != AXE_SHA256:
        raise SystemExit('::error::empreinte inattendue pour ' + AXE_URL)
    return data.decode('utf-8')


RUN = """async ([core, rules, scope, extra, scoped]) => {
  const headings = document.querySelectorAll('h1').length;
  const structural = await axe.run({exclude: core.map(s => [s])}, {
    runOnly: {type: 'rule', values: rules.concat(extra)}, resultTypes: ['violations']});
  const present = scope.filter(s => document.querySelector(s));
  const contrast = present.length ? await axe.run({include: present.map(s => [s]), exclude: core.map(s => [s])}, {
    runOnly: {type: 'rule', values: ['color-contrast']}, resultTypes: ['violations']}) : {violations: []};
  let scopedFound = [];
  for (const [rule, sels] of Object.entries(scoped)) {
    const where = sels.filter(s => document.querySelector(s));
    if (where.length) {
      scopedFound = scopedFound.concat((await axe.run({include: where.map(s => [s]), exclude: core.map(s => [s])}, {
        runOnly: {type: 'rule', values: [rule]}, resultTypes: ['violations']})).violations);
    }
  }
  const found = structural.violations.concat(contrast.violations, scopedFound)
    .filter(v => v.impact === 'serious' || v.impact === 'critical' || extra.includes(v.id))
    .map(v => ({id: v.id, impact: v.impact, nodes: v.nodes.slice(0, 5).map(n => n.target.join(' ') + ' : ' + n.html.slice(0, 160))}));
  if (headings !== 1) {
    found.push({id: 'page-has-heading-one', impact: 'moderate', nodes: [headings + " titre(s) h1 au lieu d'un seul"]});
  }
  return found;
}"""


def main():
    axe = axe_source()
    failures, checked = [], 0
    allowed = baseline()
    observed = {}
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
        # Le pointeur reste où il a cliqué : hors de la page, sinon un bouton survolé fausse le contraste.
        page.mouse.move(0, 0)
        for name in PAGES:
            resp = page.goto(BASE + '/plugins/grcmanager/front/' + name, wait_until='load')
            try:
                page.wait_for_load_state('networkidle', timeout=5000)
            except Exception:
                pass
            if not resp or resp.status != 200:
                failures.append('%s : réponse %s' % (name, resp.status if resp else 'absente'))
                continue
            page.add_script_tag(content=axe)
            scope = CONTRAST_SCOPE + (DARK_SCOPE if THEME != 'default' else [])
            extra = ['heading-order'] if name in HEADING_PAGES else []
            for v in page.evaluate(RUN, [CORE, RULES, scope, extra, SCOPED_RULES]):
                failures.append('%s : %s (%s) %s' % (name, v['id'], v['impact'], ' | '.join(v['nodes'])))
            checked += 1
            # Issue #663 : cliquet sur toutes les règles (couples page, règle).
            found = {v['id']: v for v in page.evaluate(RATCHET_RUN, [CORE, RATCHET_TAGS])}
            observed[name] = (set(found), found)
            # Issue #1072 : ordre des titres sur les pages de la rubrique « Réglementaire et vie privée ».
            if name in HEADING_PAGES_1072:
                for v in page.evaluate(HEADINGS_RUN, CORE):
                    failures.append('%s : %s (%s) %s' % (name, v['id'], v['impact'], ' | '.join(v['nodes'])))
        browser.close()
    gone = ratchet(observed, allowed, failures)
    for line in gone:
        print('::notice::accessibilité, thème %s : %s ne se produit pas sur cette version de GLPI ; s\'il '
              'ne se produit pas non plus sur l\'autre (GLPI 11 et 12), retirez-le de a11y-baseline.json' % (THEME, line))
    for line in failures:
        print('::error::accessibilité, thème %s : %s' % (THEME, line))
    print('%s  %d pages, thème %s, %d violation(s) « serious » ou « critical » sur les règles corrigées'
          % ('KO' if failures else 'OK', checked, THEME, len(failures)))
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
