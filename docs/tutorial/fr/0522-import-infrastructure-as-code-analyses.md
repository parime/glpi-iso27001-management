### Importer les analyses d'infrastructure as code d'une application (mesures A.8.9, A.8.27 et A.8.32)

Vos fichiers d'infrastructure (Terraform, CloudFormation, Kubernetes, Dockerfile...) peuvent être
analysés par des outils libres : **Checkov**, **KICS** ou **Trivy**. GLPI ne lance aucune analyse :
vous importez le rapport produit par l'outil, et le plugin suit ses constats d'un rapport à l'autre.
Il faut le droit de modifier la rubrique Sécurité du parc et la lecture des applications.

1. Produisez le rapport dans le dossier du dépôt de l'application :
   - Checkov : `checkov -d . -o sarif` (fichier `results.sarif`) ;
   - KICS : `kics scan -p . -o .` (fichier `results.json`), ou `--report-formats sarif` ;
   - Trivy : `trivy config --format json -o trivy.json .`, ou `--format sarif` ;
   - tout autre outil qui produit du SARIF 2.1.0.
2. Ouvrez Sécurité technique > **Sécurité du code**, cadre **Analyses d'infrastructure as
   code**, ou l'onglet **Sécurité du code** de l'application.
3. Choisissez l'**application** (sur la page seulement), le **fichier du rapport** (.json ou
   .sarif), puis cliquez sur **Importer le rapport**. Le message indique les constats apparus,
   toujours présents et corrigés.
4. Les constats ouverts rejoignent la liste des **alertes ouvertes** avec le badge **Infrastructure
   as code**, l'outil, leur gravité (badge coloré) et leur échéance, calculée par la politique de
   correction des vulnérabilités. Un badge indique s'ils sont **nouveaux dans le dernier rapport**
   ou **toujours présents**.
5. Après correction, importez le **rapport complet** suivant du même outil : un constat absent est
   marqué **corrigé** (liste **Constats corrigés récemment**) ; s'il revient, il est rouvert. Le même
   fichier importé deux fois et un rapport plus ancien que le dernier sont refusés, sans rien changer.
6. Sur la fiche des mesures **A.8.9**, **A.8.27** et **A.8.32**, un cadre de preuve donne le nombre
   d'applications analysées, de constats ouverts et hors délai, et de constats corrigés ces 90 derniers
   jours. Le bouton corbeille de l'historique efface les résultats d'un outil pour une application.
