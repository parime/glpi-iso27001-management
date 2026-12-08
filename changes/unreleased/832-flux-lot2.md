### Added

- **Matrice des flux : protocole applicatif, chiffrement, sites et serveurs OpenVPN de pfSense**
  (issue #832, mesures A.8.20, A.8.21 et A.8.24). La fiche d'un flux a un bloc **Protocole
  applicatif et sites** : protocole applicatif (proposé d'après le port, numéros du registre de
  l'IANA, modifiable), flux chiffré ou non (déduit du protocole quand il chiffre toujours ou jamais,
  inconnu quand le chiffrement est une option), site source et site de destination (lieux GLPI ;
  vides, ce sont les lieux des actifs liés). Deux nouveaux contrôles, en signalement : **Protocole
  non chiffré exposé sur Internet** et **Protocole d'administration non chiffré** (Telnet, VNC,
  WinRM en HTTP, SNMP v1 et v2c, ou tout protocole non chiffré sur un flux d'administration). La
  vue par zones de la matrice se regroupe aussi par **lieu GLPI**, avec un filtre de site (sous-lieux
  compris), et la liste des flux d'une case signale les **flux inter-sites**. L'import CSV accepte
  les colonnes facultatives protocole_applicatif, chiffre, site_source et site_destination. L'import
  d'une sauvegarde pfSense reprend aussi chaque serveur OpenVPN actif : tunnel entre sites (mode
  peer to peer) ou VPN d'accès à distance, avec son port, ses algorithmes de chiffrement des données,
  son condensat et son mode d'authentification (jamais la clé partagée ni la clé TLS ; la version
  minimale de TLS, absente de la sauvegarde, se saisit sur la fiche). Les écarts VPN et applicatifs
  colorent désormais aussi les cases de la vue par zones.
