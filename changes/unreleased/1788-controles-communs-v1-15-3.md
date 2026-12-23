### Changed

- **CI : contrôles de sécurité communs v1.15.3** (parime/glpi-plugin-security#74, #76). L'archive
  publiée est contrôlée aussi pour les documents et scripts internes : `tools/` et `docs/design/`
  n'y sont plus livrés. Un contrôle dans un vrai GLPI vérifie aussi que tout secret chiffré par
  GLPIKey est déclaré à GLPI, pour qu'un changement de clé le rechiffre.
