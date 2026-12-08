### Décrire les VPN et leur cryptographie dans la matrice des flux

Suite de {{step:0150-maintain-network-flow-matrix}} : la matrice des flux décrit aussi les VPN
(tunnels site à site, tunnels vers un partenaire, accès à distance des nomades) et compare leurs
algorithmes à une politique de cryptographie.

1. Un administrateur vérifie la politique dans Configuration > Plugins > GRC Manager, onglet
   **Parc**, bloc **Politique de cryptographie des VPN**. Les valeurs par défaut reprennent les
   recommandations publiques de l'ANSSI pour IPsec et TLS (liens dans le bloc) : AES-128 ou
   AES-256, SHA-2, groupes Diffie-Hellman d'au moins 2048 bits ou courbes elliptiques d'au moins
   256 bits, IKEv2, TLS 1.2 et 1.3, renouvellement des clés de la phase 2 toutes les heures.
   Adaptez-les si besoin ; **Revenir aux valeurs de l'ANSSI** les remet.
2. Ouvrez Parc > Sécurité du parc > **Matrice des flux** et créez un flux de type **VPN d'accès à
   distance** : population (groupe GLPI), authentification, et **Authentification multifacteur
   (MFA)** à **Oui** si un second facteur est exigé de chaque utilisateur.
3. Sur la fiche d'un tunnel ou d'un VPN d'accès à distance, remplissez le bloc **VPN** :
   technologie, version d'IKE, chiffrement, intégrité, groupes Diffie-Hellman, PFS et durées de vie
   pour IPsec ; versions et suites TLS pour OpenVPN et les VPN SSL. WireGuard n'a aucun paramètre à
   choisir.
4. Une sauvegarde pfSense importée remplit ces paramètres pour chaque tunnel IPsec et crée un VPN
   d'accès à distance pour les clients nomades ; la MFA reste à déclarer sur la fiche.
5. Les écarts apparaissent dans la colonne **Contrôles** : **VPN utilisateur sans MFA**, **Clé
   partagée sur un VPN d'accès à distance**, **Algorithme VPN faible ou obsolète**, **Paramètre VPN
   hors de la politique de cryptographie**, **IKEv1 en mode agressif**, **Sans confidentialité
   persistante (PFS)**, **Durée de vie des clés VPN trop longue**. Rien n'est modifié sur les
   équipements : corrigez la configuration, puis la fiche.
6. La fiche des mesures A.8.24 et A.8.21 (GRC > Mesures de sécurité (SoA)) affiche le cadre **Cryptographie des
   VPN**, preuve à présenter à l'auditeur.
