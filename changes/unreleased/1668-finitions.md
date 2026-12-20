### Fixed

- **GLPI 12 : plus d'avertissement de dépréciation du jeton CSRF** (issue #1668). Les pages du plugin
  qui préparaient un jeton par `Session::getNewCSRFToken()` (configuration, fin de vie des modèles,
  approbations de politiques et de la SoA, veille logicielle, périmètre, notation et risque
  résiduel) passent par une aide qui garde le jeton sous GLPI 11, où il est toujours vérifié, et ne
  l'appelle plus sous GLPI 12, qui protège les formulaires sans jeton.
- **Tests de reprise : colonne « Preuve » allégée** (issue #1668, suite de #1647). Chaque ligne
  n'affiche plus qu'un bouton **Joindre** ; le champ fichier s'ouvre au clic.
- **Traduction** : « Component » s'affiche désormais « Composant » en français (au lieu de
  « Composante »), dans les écrans SBOM, Dependency-Track, conformité du personnel et maturité.
- **Mise à jour depuis une ancienne version** : l'installation s'arrêtait sur « Unknown column
  'origin' in glpi_plugin_grcmanager_parkcves » quand la base précédait à la fois #1620 et la colonne
  `origin` des CVE du parc ; la colonne `origin` est maintenant ajoutée avant `platforms`.
- **Règles de licences SBOM** (issue #1668, suite de #1446) : le bouton **Retirer toutes les
  règles** demande désormais une confirmation, comme les autres suppressions du plugin.
