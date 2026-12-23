# Déclaration d'accessibilité de GRC Manager

[English version](ACCESSIBILITY.en.md)

Cette déclaration porte sur le plugin GRC Manager pour GLPI 11 et GLPI 12 : les écrans
d'exploitation (menus du plugin), la page de configuration du plugin et ses formulaires. Elle suit
l'issue [#663](https://github.com/parime/glpi-iso27001-management/issues/663).

## État de conformité

GRC Manager est **partiellement conforme** au niveau **AA** du RGAA 4.1 et des WCAG 2.2.

Ce classement s'appuie sur des **tests automatisés seulement**. Aucun audit manuel des
106 critères du RGAA n'a été mené : aucun taux de conformité RGAA n'est donc annoncé. Les tests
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

## Défauts connus

### Dans le plugin

Ce sont les couples (page, règle) qui restent dans `tests/security/a11y-baseline.json` :

- **Ordre des titres sous GLPI 11** : l'en-tête des formulaires génériques (h3) et les titres de
  leurs sections viennent du cœur de GLPI 11. Sont concernés les formulaires des registres RGPD,
  des modèles de messages de crise, des scénarios, des procédures de remédiation, des campagnes de
  maturité, ainsi que les listes des événements de conformité et des règles de couverture.
- **Taille des cibles** (WCAG 2.5.8) : cases à cocher des actions de masse (20 px) dans les
  listes des exigences du SMSI, des mesures, des actions de traitement et de l'exposition aux
  fuites. Ces cases sont dessinées par le cœur de GLPI.

### Dans le cœur de GLPI 12

Ces défauts ne se corrigent pas dans le plugin. Ils seront signalés aux développeurs de GLPI.
Le contrôle en intégration continue exclut ces éléments du cœur (liste `CORE` de
`tests/security/a11y-check.py`) ou les admet dans la référence :

- champ de date créé par `fields.dateField` (champ visible `*_input` de flatpickr) sans libellé
  associé, sur les fiches de politique et d'audit ;
- titres de section des formulaires génériques (`card-subtitle fs-4`) qui sautent un niveau ;
- formulaire de ticket utilisé par les incidents de sécurité : éditeur TinyMCE dans une iframe
  sans titre, champ d'ajout de fichier sans libellé, attribut `aria-controls` invalide sur
  l'accordéon, deux régions portant le même nom ;
- notifications (toasts) : texte blanc sur bleu clair (#80abe4, 2,4:1) pour l'en-tête
  « Information », contenu placé hors des régions de la page ;
- infobulle Bootstrap du formulaire générique ouverte au chargement et rattachée à `<body>`,
  hors des régions de la page (formulaire d'exercice des droits RGPD) ;
- libellés des cartes « grand nombre » du tableau de bord sous le seuil de contraste ;
- palette sombre `darker` : liens gris moyen (#888 sur #242323) et badges d'entité ;
- cases à cocher des actions de masse de 20 px, sans espace suffisant autour (WCAG 2.5.8).

## Ce qui n'a pas été vérifié

- **Vérification manuelle au clavier seul et au lecteur d'écran (NVDA)** sur les cinq parcours
  clés de l'issue #663 : déclarer un incident, coter un risque, valider une mesure de la SoA,
  répondre à une demande de preuve, approuver une politique. Cette vérification demande une
  personne et un lecteur d'écran réel. Elle reste à faire et sera consignée dans l'issue.
- **Compte limité** : la passe complète de décembre 2026 a utilisé le compte super-administrateur.
  Le compte limité a été audité en novembre 2026.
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
- **Environnements** : GLPI 12.0 pour l'audit complet ; GLPI 11.0 et 12.0 en intégration continue,
  avec le jeu de données des tests de sécurité.

## Signaler un défaut

Ouvrez une issue sur
[GitHub](https://github.com/parime/glpi-iso27001-management/issues) avec l'étiquette
`accessibility`. Indiquez la page, le navigateur et, si vous en utilisez une, l'aide technique
(lecteur d'écran, agrandisseur, commande vocale).
