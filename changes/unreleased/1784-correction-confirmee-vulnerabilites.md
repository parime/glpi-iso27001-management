### Changed

- **Vulnérabilités du parc : correction confirmée par l'inventaire** (mesure A.8.8). Une
  vulnérabilité qui n'est plus trouvée ne compte comme corrigée que si chaque machine qui portait la
  version touchée a remonté depuis un inventaire récent (moins de 30 jours), ou a été retirée de
  GLPI. Sinon sa correction reste **à confirmer** : elle reste ouverte et son délai court toujours.
  Quand la version touchée est toujours installée mais que la source ne la vise plus, la
  vulnérabilité est **close** sans compter comme corrigée. Une vulnérabilité qui revient après une
  correction confirmée est signalée comme **régression** sur sa ligne et dans les indicateurs.
