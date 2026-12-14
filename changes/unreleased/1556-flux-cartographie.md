### Security

- **Calque des flux de la cartographie sous le droit de la matrice des flux** (issue #1556). La
  cartographie du SI (page et onglet « Cartographie du SI » des matériels, applications et
  processus) suit le droit de la rubrique « Risques » ; son calque des flux lisait pourtant la
  matrice des flux, registre sensible cloisonné par entité. Le calque n'est plus proposé sans le
  droit des registres sensibles, et seuls les flux des entités de la session sont lus (source,
  destination, protocole, ports, parcours du graphe). L'onglet « Classification » ne montre plus le
  nombre de flux de publication vers Internet sans ce droit ; l'exposition retenue pour l'actif
  reste affichée. Les profils qui ont les deux droits voient la carte comme avant.
