### Added

- **Base des événements de perte et cotation suggérée par l'historique** (issue #1183, exigence
  6.1.2). Pertes, quasi-accidents et gains reliés à un risque du registre et, au choix, à un ticket,
  un problème, un changement ou un incident de sécurité de GLPI ; page **Événements de perte** dans
  la rubrique Analyses de risques (même droit que le registre des risques, entités de la session). Les trois
  dernières années suggèrent la probabilité (fréquence annuelle des pertes et quasi-accidents) et
  l'impact (plus grande perte comparée aux critères d'impact économique) de chaque risque : onglet
  **Événements de perte** sur la fiche du risque, avec une alerte quand la cotation actuelle est plus
  basse, cadre des risques sous-estimés et carte du tableau de bord. Un incident de sécurité résolu
  ou clos se reporte sans double saisie (titre, date, risque, ticket et total de ses coûts repris),
  depuis la page ou l'onglet de l'incident. Critères (bornes financières de l'impact, bornes de
  fréquence de la probabilité) dans Configuration > Plugins > GRC Manager, onglet **Risques**. Rien
  n'est modifié automatiquement sur les risques.
