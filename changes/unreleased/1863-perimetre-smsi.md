### Added

- **Périmètre du SMSI** (issue #1863, exigence 4.3). Nouvelle page Organisation du SMSI > Exigences
  et périmètre > Périmètre du SMSI, une par entité : déclaration de périmètre et limites
  organisationnelles, physiques et techniques ; éléments inclus choisis parmi les objets GLPI
  (entités, lieux, processus métier, applicatifs, groupes, fournisseurs) ou en texte libre ;
  exclusions, chacune avec sa justification ; interfaces et dépendances avec la nature de l'échange.
  Version figée (copie, empreinte SHA-256, PDF) soumise aux approbateurs choisis, sur le modèle de
  l'approbation de la matrice des responsabilités : l'auteur ne s'approuve pas, un refus suffit,
  changements depuis la version approuvée, historique des révisions, brouillon en PDF, prochaine
  revue avec rappel dans « Mon espace GRC » (versions à approuver, revue à mener). Contrôles de
  cohérence : fournisseurs au risque élevé ou critique absents des interfaces, processus métier
  exclus qui portent des risques du registre. L'exigence 4.3 renvoie désormais vers cette page et
  affiche l'état du périmètre. Réglages (fréquence de revue, approbateurs proposés) dans la
  configuration du plugin, onglet Personnes et politiques. Droits de la rubrique Organisation du
  SMSI et accès au SMSI, entité active seulement, aucune entrée publique.

### Changed

- Les exigences des clauses 4 à 10 et le périmètre du SMSI sont regroupés sous l'onglet
  « Exigences et périmètre » de la rubrique Organisation du SMSI (barre de 7 onglets au plus).
