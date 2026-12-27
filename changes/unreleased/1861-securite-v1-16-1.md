### Security

- **Contrôles de sécurité communs v1.16.1** (PR #1861, depuis v1.15.6) : règle Semgrep bloquante
  contre un secret déchiffré par `GLPIKey::decrypt()` écrit dans un fichier ou un journal, essai
  CSRF de la matrice d'accès commune valable sous GLPI 12 (en-têtes `Origin` et `Sec-Fetch-Site`
  d'un autre site), téléchargement d'axe-core fiable pour le parcours des pages (registre npm,
  jsDelivr puis unpkg, empreinte vérifiée).
