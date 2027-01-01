### Added

- **IT-Grundschutz du BSI appliqué objet par objet** (issue #1873). Après l'import et l'activation du catalogue
  Grundschutz++ du BSI, l'écran Réglementations > Guides nationaux > IT-Grundschutz permet de décrire des objets
  cibles (une application, un processus, un équipement, un lieu, ou un groupe d'éléments semblables). Chaque objet
  reçoit les exigences de ses catégories et de son niveau de sécurité, normal ou élevé.
- Chaque exigence se vérifie sur chaque objet : statut, justification, responsable, échéance et preuve, une par une
  ou plusieurs à la fois. Le taux de conformité distingue les exigences obligatoires (MUSS), attendues (SOLLTE) et
  facultatives (KANN) ; il existe aussi en carte de tableau de bord. Les exigences non tenues se reprennent dans un
  risque du registre, et un risque existant peut être lié à un objet cible.
- Le plugin ne contient aucun texte du BSI : vous importez le catalogue vous-même, sa source et sa licence
  (CC BY-SA 4.0) sont affichées. Pour un catalogue déjà importé, choisissez « Importer une nouvelle version » avec le
  même fichier afin de compléter les niveaux et les catégories.

### Changed

- Un référentiel personnalisé auquel des objets cibles sont rattachés ne peut plus être supprimé (issue #1873) :
  supprimez d'abord les objets, ou désactivez seulement le référentiel.
