# Tests de sécurité de bout en bout

Lancés par la CI (`ci.yml`, deux jobs par version de GLPI) par `.github/scripts/security-e2e.sh`, dans des
instances GLPI jetables :

| Job (GLPI 11 et 12) | Étapes de `security-e2e.sh`, dans l'ordre |
|---|---|
| anciennes adresses, profils limités | `old-urls matrix-limited` ; `matrix-limited` : gestionnaire, puis sans droit, lecteur et général en parallèle, entre deux comptages |
| super-admin, édition, XSS, JavaScript, accessibilité, purge | `matrix-admin edit xss js a11y purge` ; `matrix-admin` : gestionnaire, puis super-admin |

`js`, `a11y` et `old-urls` ouvrent trois navigateurs en parallèle, chacun sur sa tranche de pages
(`BROWSER_SHARDS`). `js` et `a11y` restent après les étapes qui remplissent les pages.

Chaque job crée son propre jeu de données : une étape ne doit compter que sur celles de son job. Le
gestionnaire (`limited`) passe donc avant les autres profils dans les deux moitiés de la matrice : ils contrôlent
aussi ce qu'il a écrit. Les jobs
« Installation reelle sur GLPI (Docker) » et « Installation reelle sur GLPI 12 (Docker) », exigés par la protection
des branches, font le bilan : ils échouent si un job de leur version échoue, est annulé ou ne tourne pas.


| Script | Rôle |
|---|---|
| `setup.php` | crée le jeu de données (deux entités A et B, profils limités) et affiche les identifiants en JSON ; `setup.php xss '<json>'` crée les données piégées |
| `access-matrix.sh` | matrice de contrôle d'accès, une fois par profil (`none`, `reader`, `limited`, `general`, `admin`) |
| `xss-check.sh` | vérifie qu'aucune page ne restitue la charge piégée sans échappement |
| `js-errors.py` | ouvre l'accueil et chaque page de `front/` dans Chromium (Playwright) : aucune erreur JavaScript ni boîte de dialogue |
| `a11y-check.py` | axe-core sur des pages clés, en thème clair puis sombre (`a11y-palette.php`) : aucune violation grave des règles d'accessibilité déjà corrigées (#663) ; cliquet sur toutes les règles : aucun nouveau couple (page, règle) en défaut hors de `a11y-baseline.json` |
| `a11y-audit.py` | audit complet (toutes les règles axe-core WCAG 2.2 A et AA et bonnes pratiques) de toutes les pages de `front/`, nœuds en défaut par page et par règle, en JSON et en Markdown ; lancé à la main sur une instance, en tranches parallèles (`A11Y_SHARD=i/n`, puis `--report`) ; avec `A11Y_RECORDS=1`, fiches existantes (première fiche de chaque liste) onglet par onglet (#663) |
| `a11y-keyboard.py` | parcours au clavier seul des écrans des cinq parcours clés (déclarer un incident, coter un risque, valider une mesure, répondre à une demande de preuve, approuver une politique) : focus visible, nom accessible, piège au clavier, bouton d'action atteint ; lancé à la main sur une instance (#663) |
| `a11y-reflow.py` | largeur de 320 px et zoom de 200 % sans défilement horizontal, cadres défilants atteints au clavier, erreurs reliées à leur champ, aides sans champ comptées ; pages publiques avec `A11Y_URLS` ; lancé à la main sur une instance (#663) |
| `forms-tour.py`, `setup-forms.php` | combien de formulaires `front/*.form.php` sont vraiment affichés avec le jeu de données ; ouvre les fiches de chaque type, chacun de leurs onglets, puis toutes les pages liées ; erreurs PHP et JavaScript relevées, axe-core avec `FORMS_AXE=1` ; un formulaire jamais affiché est en échec, sauf s'il est dans `forms-not-covered.txt` avec sa raison ; lancé à la main sur une instance jetable, dont il change les réglages (#2035) |
| `edit-scenarios.py` | modifie des fiches dans Chromium et relit les valeurs ; refus du serveur : saisie gardée, message relié au champ (#2035) |
| `everyday-use.py` | usage courant, sans navigateur : chaque lien proposé à un compte limité s'ouvre (ni refus ni page introuvable) ; chaque formulaire d'ajout rempli avec des textes trop longs, des nombres énormes et des dates impossibles ne donne jamais de page d'erreur ni de nom « N/A » |
| `old-urls.py` | anciennes adresses (`old-urls.txt`) et anciennes ancres de la configuration (`config.php#<bloc>`, carte `data-anchors`) redirigées vers leur nouvelle place, avec un fil d'Ariane, en super-admin puis en lecteur (#1050) |
| `purge.php` | supprime le jeu de données (entités et comptes « Securite ISO … », objets nommés « … securite ») d'une instance de test partagée ; `--dry-run` compte sans supprimer |
| `section-only-profile.php`, `section-only-profile.sh` | jeu de données et contrôles communs des profils « une seule rubrique » (droits par rubrique, #1481), inclus par les fragments `1481-droits-*` |
| `volume/` | gros jeu de données fictif et mesure du temps, des requêtes SQL et de la mémoire de chaque page et tâche planifiée ; lancé à la main sur une instance jetable, voir `volume/README.md` (#2042) |
| `not-covered.txt` | pages de `front/` volontairement non testées, avec la raison |

## Parcours de toutes les pages et anciennes adresses (#1050)

Le parcours de toutes les pages est celui de la sécurité commune
([glpi-plugin-security](https://github.com/parime/glpi-plugin-security), `checks/check-pages.sh`
et `checks/crawl-pages.py`), lancé par `.github/workflows/security.yml` sur chaque PR, en GLPI 11 et
12, avec l'administrateur et le lecteur de l'entité A (`pages-accounts`). Il découvre les pages
seul (menus, onglets, sous-pages, `front/*.php`, fiches) et signale les codes 404, 500 et 403 à
tort, les pages blanches, les erreurs PHP et JavaScript, le fil d'Ariane absent ou différent du
menu, et les écrans qu'aucun menu n'atteint. Une nouvelle page est parcourue sans rien modifier.

Les anciennes adresses sont vérifiées par `old-urls.py` (job « anciennes adresses, profils limités » de `ci.yml`,
GLPI 11 et 12). Une page déplacée ajoute sa ligne à `old-urls.txt` ; une ancre de la
configuration déplacée n'a rien à ajouter (le script lit la carte `data-anchors` de la page).

Lancement local, sur une instance où le plugin et le jeu de données (`setup.php`) sont installés :

```sh
# Anciennes adresses (conteneur GLPI « glpi », image Playwright de la CI)
bash .github/scripts/security-e2e.sh old-urls
# ou, avec Playwright installé sur le poste :
python3 tests/security/old-urls.py http://localhost:8080 glpi:glpi 'iso-lecteur:Secrev#2026'

# Parcours de toutes les pages (clone de glpi-plugin-security à côté du plugin)
GLPI_CONTAINER=glpi bash ../glpi-plugin-security/checks/check-pages.sh . grcmanager ''   'php plugins/grcmanager/tests/security/setup.php' error 3000 'glpi:glpi iso-lecteur:Secrev#2026'
```

## Parcours des formulaires (#2035)

```sh
# Active toutes les normes et les options, complète le jeu de données et donne la liste des fiches à ouvrir
docker exec -u www-data glpi php plugins/grcmanager/tests/security/setup.php forms | tail -1 > fiches.json
FORMS_AXE=1 python3 tests/security/forms-tour.py http://localhost:8080 glpi:glpi fiches.json rapport.json
# En tranches parallèles : FORMS_SHARD=1/3, 2/3, 3/3, puis
python3 tests/security/forms-tour.py --report rapport-1.json rapport-2.json rapport-3.json
```

Un nouveau formulaire sans donnée d'essai apparaît en échec : ajouter une fiche dans `setup.d/`, ou une ligne
« nom.form.php raison » dans `forms-not-covered.txt`.

## Ajouter les tests d'une fonctionnalité : un nouveau fichier par script

Ne pas allonger les quatre scripts ci-dessus : toutes les branches les modifient en même temps et
entrent en conflit. Une fonctionnalité ajoute ses propres fichiers, nommés `<issue>-<sujet>`
(exemple complet : `852-mfa-coverage`) :

| Dossier | Chargé par | Contenu |
|---|---|---|
| `setup.d/<issue>-<sujet>.php` | `setup.php` (jeu de données) | données des entités A et B ; ajoute ses identifiants à `$ids` |
| `setup-xss.d/<issue>-<sujet>.php` | `setup.php xss` | données piégées avec `$canary` ; ajoute ses identifiants à `$out` |
| `access-matrix.d/<issue>-<sujet>.sh` | `access-matrix.sh` | contrôles par profil (`case $ROLE in ...`) |
| `xss-check.d/<issue>-<sujet>.sh` | `xss-check.sh` | `check "<libellé>" "$P/<page>"` |

Les fragments sont chargés à la fin du script, dans l'ordre des noms, et voient ses variables et
fonctions :

- `setup.php` : `$DB`, `$ids`, `$a` et `$b` (entités), `$add($objet, $champs)`. Le script est
  relancé plusieurs fois, aussi sur une instance déjà utilisée (la CI le lance deux fois de suite
  et exige les mêmes identifiants et le même nombre de lignes) : `$add` et
  `$insertOnce($table, $ligne)` retrouvent l'objet ou la ligne existante (nom, titre, code, type,
  entité, clés étrangères) avant de créer ; un autre appel vérifie d'abord que ses données
  n'existent pas (`countElementsInTable`, `getFromDBByCrit`).
- `setup.php xss` : `$DB`, `$ids` (jeu de données), `$out`, `$canary`, `$insert($table, $ligne)`,
  `$update($table, $ligne, $id)` (tables sans le préfixe `glpi_plugin_grcmanager_`).
- `access-matrix.sh` : `$ROLE`, `$P` (URL de `front/`), `id <clé>`, `code`, `body`, `csrf`,
  `expect <libellé> <attendu> <obtenu>`, `contains <libellé> <texte> oui|non <contenu>`,
  `tab <itemtype> <onglet> <id>`, `readable <pages...>` (refusées sans droit, ouvertes au lecteur
  et au super-admin, comme la liste `READABLE`), `$SEE_B`, `$DENY` et `$IS_ADMIN`. Les fragments
  sont chargés pour **chaque** profil (`none`, `reader`, `general`, `limited`, `admin`), même ceux
  dont la partie commune s'arrête plus tôt (issue #1079). Le journal donne le nombre de cas
  exécutés par profil (`INFO profil reader : N cas executes, dont M dans les fragments`), et la
  matrice échoue si un fragment nomme le profil courant (`reader)`, `limited|admin)`,
  `[ "$ROLE" = none ]`) sans y exécuter aucun cas.
- `xss-check.sh` : `$P`, `id`, `xid`, `check <libellé> <url>`, `tab`.

Le contrôle commun de couverture (glpi-plugin-security v1.9.1 et suivantes) trouve le chemin d'une
page dans `access-matrix.d/` : une page testée dans un fragment n'a pas à figurer dans la liste
`READABLE` d'`access-matrix.sh` (appeler `readable front/<page>.php` dans le fragment).
