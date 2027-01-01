### Fixed

- **Gros dossiers de preuves** (issue #2030) : la génération s'arrêtait faute de mémoire dès environ
  2 000 pièces, et sa durée s'envolait avec leur nombre. L'archive est maintenant écrite en une fois et
  l'index mis en page par parties, dans un seul PDF : 5 000 pièces passent avec la mémoire habituelle
  de GLPI (256 Mo).
- **Index du dossier de preuves complet** (issue #2030) : au-delà d'une vingtaine de pièces pour une même
  mesure, les dernières sortaient de la page. Chaque pièce a maintenant sa propre ligne. Un dossier déjà
  archivé garde son ancien index : le générer de nouveau si une mesure a beaucoup de pièces.
- **Archive du dossier de preuves** (issue #2030) : la copie temporaire est retirée du serveur dès la fin
  de la génération, et un échec d'enregistrement (type ZIP refusé, disque plein) est signalé au lieu de
  donner un dossier vide.
