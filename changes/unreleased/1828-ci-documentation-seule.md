### Changed

- **CI : une PR de documentation seule ne lance plus les jobs lourds** (glpi-plugin-security
  v1.15.6). README et autres `.md` de la racine, `.md` et captures de `docs/`, fragments de
  CHANGELOG, formulaires d'issue et fiche du catalogue (`grcmanager.xml`) : installations réelles
  sur GLPI 11 et 12, PHPUnit, qualité PHP, parcours des pages, mise à jour et tests d'intégration
  sont sautés (« skipped », accepté pour un contrôle exigé). `docs/INTEGRATION*.md` et
  `docs/tutorial/`, lus par les tests, et tout autre fichier, même inconnu, lancent tout ; push,
  nuit et lancement manuel aussi. Les contrôles légers (hygiène du dépôt, fiche du catalogue par
  xmllint, charte, archive, secrets, Semgrep, CodeQL) et l'analyse SonarQube Cloud tournent
  toujours.
