### Added

- **Import des analyses d'infrastructure as code (Checkov, KICS, Trivy, SARIF)** (issue #1447,
  mesures A.8.9, A.8.27 et A.8.32). Sur la page **Sécurité du code** (cadre **Analyses
  d'infrastructure as code**) et dans l'onglet **Sécurité du code** d'une application, un formulaire
  importe le rapport d'une analyse de fichiers Terraform, CloudFormation, Kubernetes ou Dockerfile :
  SARIF 2.1.0 (Checkov `-o sarif`, KICS, Trivy ou tout outil SARIF), JSON de KICS et JSON de Trivy
  (`trivy config --format json`). Le JSON natif de Checkov, non décrit par sa documentation, n'est
  pas lu. Chaque rapport d'un outil est comparé au précédent pour la même application : constats
  apparus, toujours présents, corrigés (absents du rapport) ou réapparus ; le même fichier importé
  deux fois et un rapport plus ancien que le dernier sont refusés. Les constats ouverts rejoignent
  les alertes de la sécurité du code (badge **Infrastructure as code**, gravité colorée, échéance de
  la politique de correction, indicateur des alertes hors délai) ; historique des imports et liste
  des constats corrigés ; cadre de preuve sur A.8.9, A.8.27 et A.8.32. GLPI ne lance aucune analyse ;
  le fichier (10 Mo et 5 000 constats au plus) est seulement décodé comme du JSON, jamais conservé ni
  exécuté, et aucun extrait de code n'est gardé. Droits : ceux de la sécurité du code (lecture du
  plugin et des applications) ; import et effacement : modification du plugin, pour une application
  des entités de la session.
