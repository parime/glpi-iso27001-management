### Security

- **Contrôles de sécurité communs v1.17.0** (depuis v1.15.6, parime/glpi-plugin-security#62) :
  cliquet de couverture des tests (la couverture globale, tests unitaires et d'intégration, ne peut
  plus passer de plus de 0,5 point sous le seuil `.github/coverage-baseline.txt`, qui ne fait que
  monter), OpenSSF Scorecard (`.github/workflows/scorecard.yml`), rapport qualité joint à chaque
  version publiée (couverture, notes SonarQube Cloud, PHPStan, tests, Scorecard, contrôles du
  commit), badges OpenSSF Scorecard et niveau PHPStan dans les README ; et ce qu'apportait v1.16 :
  règle Semgrep bloquante contre un secret déchiffré par `GLPIKey::decrypt()` écrit dans un fichier
  ou un journal, essai CSRF de la matrice d'accès valable sous GLPI 12, téléchargement fiable
  d'axe-core pour le parcours des pages.
