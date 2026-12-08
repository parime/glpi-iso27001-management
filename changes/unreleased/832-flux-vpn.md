### Added

- **Matrice des flux : VPN d'accès à distance, paramètres cryptographiques des VPN et protocoles
  VPN** (issue #832, mesures A.8.20, A.8.21 et A.8.24). Nouveau type de flux **VPN d'accès à
  distance** (nomades, télétravail) avec le groupe GLPI des utilisateurs concernés, la méthode
  d'authentification et la MFA ; nouveaux protocoles GRE, ESP, WireGuard, OpenVPN et VPN SSL. La
  fiche d'un tunnel ou d'un VPN d'accès à distance a un bloc **VPN** : technologie, version d'IKE,
  chiffrement, intégrité, groupes Diffie-Hellman, PFS, durées de vie des phases 1 et 2, versions et
  suites TLS (WireGuard : paramètres fixés par le protocole). Nouveaux contrôles, en signalement
  seulement : VPN utilisateur sans MFA, clé partagée sur un VPN d'accès à distance, algorithme
  faible ou obsolète (DES, 3DES, MD5, SHA-1, groupes DH 1 et 2, SSLv3, TLS 1.0 et 1.1), paramètre
  hors de la politique de cryptographie, IKEv1 en mode agressif, absence de PFS, durée de vie trop
  longue. La **politique de cryptographie des VPN** (algorithmes, versions d'IKE et de TLS, durées de
  vie maximales) se règle dans Configuration > Plugins > GRC Manager, onglet **Parc** ; ses valeurs
  par défaut reprennent les recommandations de l'ANSSI pour IPsec (DAT-NT-003, version 1.1 du
  3 août 2015) et pour TLS (SDE-NT-35, version 1.2 du 26 mars 2020), et le bouton **Revenir aux
  valeurs de l'ANSSI** les remet. La fiche des mesures A.8.24 et A.8.21 affiche le cadre
  **Cryptographie des VPN** (VPN décrits, paramètres renseignés, écarts, VPN d'accès à distance sans
  MFA). L'import d'une sauvegarde pfSense (config.xml) reprend les paramètres de chaque tunnel IPsec
  (jamais la clé) et crée un VPN d'accès à distance pour les clients nomades (phase 1 « mobile ») ;
  un tunnel déjà importé reçoit ses paramètres à l'import suivant. L'export Stormshield ne contient
  pas la configuration des tunnels : les paramètres s'y saisissent sur la fiche.
