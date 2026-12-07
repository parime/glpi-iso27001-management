### Added

- **Sécurité du cloud public par import des rapports Prowler et ScoutSuite** (issue #857, mesures
  A.5.23 et A.8.9). Nouvelle page **Parc > Sécurité du parc > Durcissement > Sécurité du cloud
  public** : on importe le rapport JSON-OCSF de Prowler (`prowler aws -M json-ocsf`, aussi Azure,
  GCP, Microsoft 365, Kubernetes) ou le fichier `scoutsuite_results_*.js` de ScoutSuite. Les
  contrôles en échec deviennent des constats par compte cloud et par service, avec leur gravité,
  leurs références CIS et ISO/IEC 27001 et la correction conseillée par l'outil, suivis d'un import
  à l'autre (nouveau, toujours présent, corrigé) ; réimporter le même rapport ne crée aucun
  doublon. Chaque compte se lie à son fournisseur du registre (proposé d'après le nom), dont
  l'onglet **Sécurité** montre alors les constats ouverts. Sur un constat, une non-conformité ou
  une action de traitement d'un risque est proposée sur clic seulement. Preuve sur les mesures
  A.5.23 et A.8.9, indicateur de risque des constats critiques ou élevés ouverts, source de la vue
  Sécurité 360° d'un ordinateur. Lecture seule : le plugin ne se connecte à aucun compte cloud, ne
  conserve pas le fichier et n'exécute rien de son contenu (JSON strict, taille plafonnée).
