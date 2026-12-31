# Déclaration d'accessibilité de GRC Manager

[English version](ACCESSIBILITY.en.md)

Cette déclaration porte sur le plugin GRC Manager pour GLPI 11 et GLPI 12 : les écrans
d'exploitation (menus du plugin), la page de configuration du plugin et ses formulaires. Elle suit
l'issue [#663](https://github.com/parime/glpi-iso27001-management/issues/663).

## État de conformité

Le niveau **visé** est le niveau **AA** du RGAA 4.1 et des WCAG 2.2. La conformité **n'est pas
établie** : aucun audit des 106 critères du RGAA n'a été mené, et aucun taux n'est donc annoncé.

Ce qui suit s'appuie sur des **tests automatisés seulement**. Les tests
automatisés ne détectent qu'une partie des défauts possibles. Une page sans violation détectée
n'est pas forcément conforme.

## Résultats des tests

Audit complet, avec toutes les règles axe-core WCAG 2.0, 2.1 et 2.2 A et AA plus les bonnes
pratiques, sur toutes les pages du plugin qu'on ouvre sans paramètre. Compte super-administrateur,
GLPI 12.0, décembre 2026 :

| Thème | Pages auditées | Pages sans violation détectée | Nœuds en défaut (contraste) |
|---|---|---|---|
| Clair (palette par défaut) | 187 | 157 | 43 |
| Sombre (palette `darker`) | 186 | 140 | 104 |

Les défauts propres au plugin relevés par cet audit ont ensuite été corrigés : contraste des
boutons, aides et cases des formulaires en thème sombre, ordre des titres, en-têtes de tableau
vides. Le détail par page et par règle est publié dans l'issue #663.

En intégration continue, sous GLPI 11 et GLPI 12, en thème clair et sombre, sur environ 120 pages
clés :

- aucune violation grave (« serious » ou « critical ») n'est admise sur les règles déjà
  corrigées ;
- un cliquet empêche toute nouvelle violation, quelle que soit sa gravité, d'une règle qui passait
  sur une page.

Les violations encore admises sont listées dans `tests/security/a11y-baseline.json`.

### Fiches existantes et leurs onglets

L'audit complet ouvre les formulaires en création. Une seconde passe ouvre une fiche existante de
chaque formulaire, puis chacun de ses onglets propres au plugin (`A11Y_RECORDS=1`). Sur le jeu de
données de l'instance de test, 22 fiches ont pu être ouvertes, soit 104 couples (fiche, onglet).
Compte super-administrateur, GLPI 12.0, décembre 2026 :

| Thème | Couples sans violation détectée, avant / après | Nœuds en défaut (contraste), avant / après |
|---|---|---|
| Clair (palette par défaut) | 30 / 97 | 132 / 6 |
| Sombre (palette `darker`) | 29 / 97 | 147 / 0 |

Corrections : nom de la fiche dans l'en-tête, titres des onglets (h2 sous le titre de la page),
frise des phases d'un incident, lien du bandeau d'échéance, dépliants « Comment est-ce calculé ? »,
onglet « Normes ». Les défauts restants viennent du cœur de GLPI (voir plus bas).

Nouvelle passe avec le jeu de données des tests de sécurité, plus complet, en thème clair : 221 couples
(fiche, onglet), dont 184 sans violation détectée. Les défauts relevés étaient surtout des titres qui sautent un
niveau et des cibles de moins de 24 px : ils sont corrigés par le script et la feuille de style communs.
Remesurés sur un échantillon de fiches et de pages, ils ne se produisent plus.

**Compte limité** (gestionnaire d'une seule entité, thème clair) : 242 pages, dont 213 sans violation détectée. Il
restait des titres qui sautent un niveau, corrigés de la même façon, et les défauts du cœur de GLPI listés plus bas.

### Corrections suivantes

Ces corrections datent d'après les mesures ci-dessus, qui n'ont pas été refaites sur toutes les pages :

- titres de section, pastille d'entité et champs en lecture seule des fiches, sous GLPI 11 et 12 ;
- boutons survolés, enfoncés ou atteints au clavier : au moins 4,5:1 avec les 18 palettes de GLPI
  pour les boutons « contour » et « fantôme » employés par le plugin. Mesure faite avec les feuilles
  de style de GLPI 11.0.13 et 12.0.2, hors d'une instance ;
- textes de couleur (rouge, vert, orange, bleu, violet) : au moins 4,5:1, mesuré de la même façon, y
  compris dans les onglets posés sur une fiche de GLPI ;
- courbes de la trajectoire et des revues d'un risque décrites en texte ; en-têtes de tableau,
  icônes et libellés complétés par un script commun (`public/js/grcmanager-a11y.js`).

### Parcours au clavier

`tests/security/a11y-keyboard.py` parcourt au clavier seul (touche Tab) les écrans des cinq
parcours clés et vérifie, dans le contenu du plugin : focus visible, nom accessible, absence de
piège au clavier, bouton d'action principal atteint. Ce contrôle automatique ne remplace pas
l'essai avec un lecteur d'écran.

### Écrans étroits, erreurs de saisie et infobulles

`tests/security/a11y-reflow.py` mesure ce que les deux autres contrôles ne voient pas. Sur les
268 pages qui s'ouvrent sans paramètre (GLPI 12.0.2, super-administrateur, jeu de données des tests
de sécurité, décembre 2026), le premier passage relevait 147 défauts. Après corrections, il en
restait 11 ; les dix pages concernées ou proches ont été corrigées puis mesurées à nouveau, sans défaut :

- **largeur de 320 px** : 53 pages défilaient dans les deux sens. Les lignes de boutons et de filtres passent
  maintenant à la ligne et les tableaux défilent dans leur cadre. À 720 px (zoom de 200 % sur un écran de
  1440 px), aucune page ne débordait ;
- **cadres qui défilent** : ils s'atteignent au clavier et portent un nom ;
- **erreurs de saisie** : un champ refusé par le navigateur porte `aria-invalid` et un message écrit dessous,
  relié par `aria-describedby`, retiré dès que la valeur convient ;
- **textes d'aide** : 448 des 521 aides relevées sont reliées à leur champ, contre 7 avant. Les autres concernent
  plusieurs champs ou une liste : rien n'est deviné ;
- **infobulles** : l'explication d'un badge ou d'un en-tête s'affiche aussi au clavier et se ferme avec Échap.
  Une même explication répétée dans la page n'ajoute qu'un seul arrêt à la touche Tab ;
- **graphiques** : textes et axes suivent la palette de GLPI, le dessin suit la largeur de l'écran, et la courbe
  de la simulation des pertes a un tableau de ses valeurs.

### Pages publiques

Le canal de signalement anonyme, le questionnaire fournisseur, le signalement par un fournisseur et la page de
confiance s'ouvrent sans compte et sans script. Mesurés avec axe-core (toutes les règles ci-dessous), y
compris après un envoi refusé : aucun défaut, et aucun défilement horizontal à 320 px. Après un refus, le titre de la page commence par
« Erreur », le premier champ en cause reçoit le focus, son message lui est relié et le résumé renvoie à
chaque champ. Dans le questionnaire, chaque groupe de champs porte le texte de sa question.

## Défauts connus

### Dans le plugin

Le dernier point correspond aux couples (page, règle) qui restent dans
`tests/security/a11y-baseline.json` :

- **Erreurs signalées par le serveur** dans les écrans de GLPI (pas les pages publiques) : elles s'affichent dans
  une notification de GLPI, sans lien avec le champ en cause.
- **Compléments posés par script** : sans JavaScript, la portée des en-têtes de tableau, le nom de
  quelques icônes, le lien des aides, le niveau annoncé des titres et l'affichage des infobulles au clavier manquent.
- **Taille des cibles** (WCAG 2.5.8) : cases à cocher des actions de masse (20 px) dans les
  listes des exigences du SMSI, des mesures, des actions de traitement et de l'exposition aux
  fuites. Ces cases sont dessinées par le cœur de GLPI.

### Dans le cœur de GLPI 12

Ces défauts ne se corrigent pas dans le plugin. Ils seront signalés aux développeurs de GLPI.
Le contrôle en intégration continue exclut ces éléments du cœur (liste `CORE` de
`tests/security/a11y-check.py`) ou les admet dans la référence :

- champ de date créé par `fields.dateField` (champ visible `*_input` de flatpickr) sans libellé
  associé : nommé par le plugin sur ses propres pages ;
- titres de section des formulaires génériques (`card-subtitle fs-4`) qui sautent un niveau : corrigé par
  le plugin (`aria-level`) sur ses propres pages ;
- formulaire de ticket utilisé par les incidents de sécurité : éditeur TinyMCE dans une iframe
  sans titre, champ d'ajout de fichier sans libellé, attribut `aria-controls` invalide sur
  l'accordéon, deux régions portant le même nom ;
- notifications (toasts) : texte blanc sur bleu clair (#80abe4, 2,4:1) pour l'en-tête
  « Information », contenu placé hors des régions de la page ;
- infobulle Bootstrap du formulaire générique ouverte au chargement et rattachée à `<body>`,
  hors des régions de la page (formulaire d'exercice des droits RGPD) ;
- libellés des cartes « grand nombre » du tableau de bord sous le seuil de contraste ;
- palette sombre `darker` : liens gris moyen (#888 sur #242323) et badges d'entité ;
- cases à cocher des actions de masse de 20 px, sans espace suffisant autour (WCAG 2.5.8) ;
- nom de l'objet dans l'en-tête des fiches (pastille `status`) sous le seuil de contraste, en clair
  et en sombre : corrigé par le plugin sur ses propres fiches seulement ;
- bouton principal plein (`btn-primary`) sous 4,5:1 avec les palettes automn, classic,
  clockworkorange, hipster, icecream, premiumred et vintage, et au survol avec auror_dark ;
- initiales des avatars de la chronologie des tickets sous le seuil de contraste ;
- page « Élément introuvable » : lien « Revenir à la page précédente » bleu sur fond rouge
  (1,5:1).

## Formulaires ouverts par les tests (#2035)

`tests/security/forms-tour.py` ouvre les fiches de chaque type, tous les onglets du plugin, puis les pages liées, et
compte les formulaires vraiment affichés : 199 sur 199, contre 74 auparavant. Les écarts qui restent sur ces pages
viennent du cœur de GLPI (chronologie des tickets, icônes de statut, titre de page des fiches).

Quand le serveur refuse une fiche, la saisie revient dans le formulaire et le message est relié à son champ
(`aria-invalid`, `aria-describedby`) si l'information manquante est le titre ou le nom. Les autres refus sont rappelés
au-dessus du formulaire, sans désigner de champ.

## Ce qui n'a pas été vérifié

- **Vérification manuelle au clavier seul et au lecteur d'écran (NVDA)** sur les cinq parcours
  clés de l'issue #663 : déclarer un incident, coter un risque, valider une mesure de la SoA,
  répondre à une demande de preuve, approuver une politique. Le parcours à la touche Tab est
  contrôlé automatiquement (voir plus haut) ; l'essai avec un lecteur d'écran réel demande une
  personne. Il reste à faire, avec la [fiche des cinq parcours](ACCESSIBILITY_NVDA.md), et sera
  consigné dans l'issue.
- **États des boutons** (survol, appui, focus) : les scripts ci-dessous mesurent les pages au repos,
  pointeur hors de la page. Un test unitaire contrôle les couleurs choisies par le plugin.
- **Documents produits par le plugin** (rapports PDF, présentations, exports CSV) : non évalués.

## Méthode

- **Outil** : axe-core 4.10.2. Le script est téléchargé depuis cdnjs et son empreinte SHA-256 est
  vérifiée à chaque lancement.
- **Navigateur** : Chromium, dans l'image Docker officielle Playwright pour Python v1.57.0
  (épinglée par empreinte), fenêtre de 1440 x 1000 pixels.
- **Règles** : étiquettes `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa` et
  `best-practice`.
- **Éléments exclus**, qui relèvent du cœur de GLPI : en-tête, menu latéral, pagination des
  listes, listes déroulantes select2, champs de date flatpickr, barre d'outils des tableaux de bord.
- **Scripts** :
  - `tests/security/a11y-audit.py` : audit complet à la demande, avec un rapport JSON et Markdown
    par page et par règle ;
  - `tests/security/a11y-check.py` : contrôle et cliquet en intégration continue, avec
    `tests/security/a11y-palette.php` pour le thème sombre.
  - `tests/security/a11y-reflow.py` : largeur de 320 px, zoom de 200 %, cadres défilants, erreurs et aides
    reliées aux champs, à la demande.
- **Environnements** : GLPI 12.0 pour l'audit complet ; GLPI 11.0 et 12.0 en intégration continue,
  avec le jeu de données des tests de sécurité.

## Signaler un défaut

Ouvrez une issue sur
[GitHub](https://github.com/parime/glpi-iso27001-management/issues) avec l'étiquette
`accessibility`. Indiquez la page, le navigateur et, si vous en utilisez une, l'aide technique
(lecteur d'écran, agrandisseur, commande vocale).
