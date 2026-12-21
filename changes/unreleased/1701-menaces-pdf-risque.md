### Added

- **Analyse des menaces : rapport PDF et création d'un risque depuis une menace** (issue #1701).
  Dans l'onglet **Analyse des menaces** d'une application :
  - le bouton **Exporter l'analyse en PDF** produit un rapport à remettre à l'auditeur (preuve
    pour A.8.25 à A.8.27) : bilan, menaces par catégorie STRIDE avec le composant, la mesure
    retenue, le statut et le risque lié, revues datées de l'analyse ;
  - le bouton **Créer un risque** d'une menace sans risque crée un risque du registre prérempli
    (application, catégorie, composant, menace, mesure retenue), le lie à la menace et ouvre sa
    fiche pour compléter la cotation. Il faut le droit de créer un risque dans l'entité de
    l'application.
