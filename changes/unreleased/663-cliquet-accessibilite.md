### Added

- **Cliquet d'accessibilité en CI** (issue #663). Le contrôle `tests/security/a11y-check.py`
  continue d'échouer sur toute violation grave d'une règle déjà corrigée. Sur ses pages clés, il
  lance aussi toutes les règles axe-core des WCAG 2.2 A et AA et les bonnes pratiques. Une règle
  qui se met à échouer sur une page où elle passait fait échouer la CI, quelle que soit sa gravité.
  La référence est `tests/security/a11y-baseline.json`, en clair et en sombre, sur GLPI 11 et 12.
  Le cliquet compte des couples (page, règle) et non des nœuds, qui varient avec les données. Un
  couple corrigé est signalé pour qu'on le retire du fichier.
