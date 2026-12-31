### Added

- **Rapports de tests d'intrusion lus automatiquement** (issue #2017, mesures A.8.8 et A.8.29). GLPI lit chaque heure
  les rapports ZAP, Nuclei, Nmap et Burp Suite déposés dans un dossier du serveur, pour l'entité et le test
  d'intrusion choisis dans Configuration > Parc. Désactivé par défaut : le serveur doit d'abord permettre un dossier
  (`PLUGIN_GRCMANAGER_SCAN_DIRS` dans `config/local_define.php`). La page des rapports de scanners montre chaque
  fichier lu ou refusé, avec la raison. Un même rapport n'est jamais importé deux fois, aucun fichier n'est supprimé,
  et un échec est signalé une seule fois.
- **Vulnérabilités signalées par les scripts de Nmap** (issue #2017) : celles des scripts de la catégorie « vuln » et
  du script « vulners » deviennent des constats, avec leur CVE et leur gravité quand Nmap les donne.

### Changed

- Page des rapports de scanners (issue #2017) : un rapport plus ancien qu'un contre-test ne change plus le résultat de
  ce contre-test.
