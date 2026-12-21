### Added

- **Analyse des menaces (STRIDE) des applications développées en interne** (issue #1688). Nouvel
  onglet **Analyse des menaces** sur la fiche d'une application (Parc > Applications), à côté du
  **Développement sécurisé** :
  - une ligne par menace : catégorie de la grille STRIDE (usurpation d'identité, altération,
    répudiation, divulgation d'informations, déni de service, élévation de privilèges), composant
    ou flux concerné, description, mesure retenue, statut (à traiter, mesure prévue, mesure en
    place, risque accepté) et lien facultatif vers un risque du registre ;
  - un bilan par catégorie, qui montre les catégories encore sans menace étudiée ;
  - des revues datées de l'analyse (personne, commentaire, nombre de menaces et de menaces
    ouvertes), avec la date de la prochaine revue (12 mois) et une alerte de revue en retard ;
  - un lien vers la documentation Microsoft qui définit les catégories STRIDE.
  Sur la fiche des mesures A.8.25 à A.8.27, un cadre de preuve compte les applications du
  registre qui ont une analyse, celles revues dans les 12 derniers mois et les menaces ouvertes.
  Droits : rubrique **Sécurité du parc** et lecture des applications, dans les entités de la
  personne.
