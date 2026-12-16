### Changed

- **CI : contrôles de sécurité communs v1.15.2** (parime/glpi-plugin-security#71). La règle Semgrep
  sur la liste d'adresses autorisées de GLPI ne signale plus `Toolbox::callCurl()` appelé avec
  `check_url_safeness` à `true`, déjà contrôlé par GLPI lui-même.
