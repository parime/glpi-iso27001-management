### Fixed

- **Installation sur les premières versions de GLPI 11.0** (issue #1700). Sur GLPI 11.0.0 à 11.0.8
  environ, l'installation s'arrêtait sur une erreur fatale : la tâche automatique des incidents de
  sécurité déclarait `cronInfo(string $name)`, alors que GLPI y déclare encore
  `CommonITILObject::cronInfo($name)` sans type. Les 39 déclarations `cronInfo()` du plugin
  reprennent la signature de GLPI (paramètre sans type, type documenté). Le contrôle de
  compatibilité de la CI charge désormais toutes les classes du plugin, et plus seulement celles
  des couches de compatibilité, y compris sur GLPI 11.0.0, la plus ancienne version prise en charge.
