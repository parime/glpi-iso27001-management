### Added

- **Virtualisation : plusieurs connexions Proxmox VE et vCenter** (issue #1635, suite de #840). Le
  cadre « Virtualisation : Proxmox VE et vCenter (lecture seule) » de l'onglet Connecteurs de la
  configuration accepte une connexion par serveur (serveurs Proxmox VE autonomes de sites différents,
  vCenter non liés), chacune avec un nom libre, son adresse, son identifiant de jeton ou son
  utilisateur vCenter, son secret chiffré par la clé de GLPI et jamais réaffiché (laissé vide, il est
  gardé), sa vérification du certificat, une entité de rangement facultative (sinon l'entité commune
  des lectures), son bouton « Tester la connexion » et le bilan de sa dernière lecture. Les hôtes et VM
  lus portent leur connexion : une VM de même nom ou de même identifiant sur deux serveurs ne remplace
  plus l'autre ; le rapprochement avec le parc, les instantanés anciens et la haute disponibilité
  couvrent toutes les connexions. La suppression d'une connexion, confirmée, efface ses lectures. Tout
  ajout, changement ou suppression est tracé dans le journal d'audit, sans le secret. Mise à jour : les
  réglages uniques existants deviennent la première connexion, avec leurs lectures, sans rien perdre.
