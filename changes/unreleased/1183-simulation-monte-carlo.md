### Added

- **Simulation de Monte-Carlo des pertes** (issue #1183, dernier lot, après le registre des événements
  de perte et l'estimation financière #541) : GRC & Conformité > Analyses de risques > Pertes financières >
  Simulation des pertes (onglet replié partagé avec les événements de perte).
  Chaque année simulée tire le nombre de pertes de chaque risque (loi de Poisson sur sa fréquence
  annuelle) et leur montant : loi bêta-PERT sur la fourchette minimum, probable, maximum de
  l'estimation financière, ou, sans estimation, loi lognormale ajustée sur les pertes réelles des trois
  dernières années (la moyenne simulée retrouve alors la perte annuelle attendue). Perte annuelle par
  risque et pour le portefeuille avant et après traitement : année moyenne, P50, P90, P95, P99,
  probabilité d'une perte dans l'année, courbe de dépassement de perte (probabilité de dépasser chaque
  montant), méthode expliquée à l'écran. Calcul à la demande (droit de modifier le registre des
  risques), résultat gardé par périmètre d'entités : l'ouverture de la page ne calcule rien et signale
  un résultat antérieur à une modification des risques ou des pertes. Graine reproductible et nombre
  d'années simulées (1 000 à 50 000, réduit automatiquement avec beaucoup de risques) réglables dans
  Configuration > onglet Risques.
