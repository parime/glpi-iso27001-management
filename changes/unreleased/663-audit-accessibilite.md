### Added

- **Audit d'accessibilité complet** (issue #663). Nouveau script `tests/security/a11y-audit.py` : il
  lance toutes les règles axe-core des WCAG 2.0, 2.1 et 2.2 (A et AA) et les bonnes pratiques sur
  toutes les pages du plugin, hors éléments du cœur de GLPI, et compte les nœuds en défaut par page et
  par règle (JSON et résumé en Markdown). Il s'exécute en tranches parallèles pour auditer les
  quelque 340 pages en quelques minutes.
