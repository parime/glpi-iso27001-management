### Added

- **Tableau QRQC d'équipe** (issue #1832, premier lot) : nouvelle page « Tableaux QRQC d'équipe » de
  la rubrique « Santé et sécurité au travail (ISO 45001) », pour la réunion courte des équipes de
  terrain, chaque jour ou chaque semaine. Un tableau par équipe (groupe de GLPI), relié au lieu ou à
  l'unité de travail du registre des accidents, avec navigation par semaine. Il réutilise les données
  du plugin au lieu de les recopier :
  - **Sécurité** (vert) : croix de sécurité du mois alimentée par le registre des accidents,
    incidents et presque-accidents (accident, alerte, jour sûr, jour à valider), jours sans accident
    depuis le dernier, boutons « + Accident », « + Presque-accident » et « + Situation dangereuse »
    qui enregistrent l'événement dans le registre (sans nom), jour sûr validé en un clic ;
  - **Objectifs de la semaine** (bleu) : trois au plus, à faire, en cours ou atteint, reliés au
    besoin à un objectif du système de management ;
  - **Performance** (jaune) : indicateur choisi dans les réglages du tableau (cible, sens attendu,
    objectif mesuré lié), valeur saisie par jour ouvré, histogramme avec la ligne de la cible, barres
    vertes ou rouges ;
  - **Actions** (gris) : non-conformités suivies par le tableau (problème, action, responsable,
    échéance), en quatre étapes jusqu'à l'efficacité vérifiée, retards signalés ; une action décidée
    en réunion crée une non-conformité rattachée à ISO 45001.
  Droits de la rubrique, accès à ISO 45001 et entités respectés ; zones d'au moins 44 px, utilisables
  au doigt, en thème clair ou sombre.
