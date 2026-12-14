### Added

- **Registre des traitements au format du modèle de la CNIL** (issue #1494, première partie,
  RGPD article 30). Nouvel export **Export au format CNIL (ODS)** sur la liste du registre : même
  présentation que le modèle de registre simplifié de la CNIL (`registre-traitement-simplifie.ods`,
  fichier du 18/02/2020, https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement),
  avec l'onglet « Liste des traitements » et une fiche de registre par traitement. Classeur
  OpenDocument généré sans bibliothèque tierce, cellules en texte seulement et neutralisées contre
  les formules ; export horodaté et inscrit au journal d'audit, limité aux entités et aux droits de
  la personne.
- **Responsable de traitement, représentant et DPO par entité** : nouveau cadre de l'onglet
  Personnes et politiques de la configuration, suivant le droit du registre des traitements
  (lecture pour voir, modification pour enregistrer, entités de la session seulement), journalisé ;
  une entité sans coordonnées reprend celles de l'entité parente. Ces coordonnées figurent en tête
  de l'export PDF et de l'export au format CNIL.
- **Sous-finalités** et **documentation des garanties de transfert** sur la fiche d'un traitement
  (champs du modèle de la CNIL), dans la recherche et les exports PDF et CSV.
