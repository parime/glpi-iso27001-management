### Security

- **Virtualisation : secret des connexions lié à leur adresse et repris au changement de clé**
  (issue #1635). Changer l'adresse d'une connexion Proxmox VE ou vCenter exige désormais de saisir à
  nouveau son secret (ou son mot de passe) : le secret enregistré n'est jamais envoyé à un autre
  serveur que celui pour lequel il a été saisi (le même serveur écrit autrement reste accepté). La
  colonne du secret est déclarée à GLPI, si bien que la commande de changement de clé de GLPI
  (`glpi:security:change_key`) la rechiffre comme les autres secrets ; sans cela, les connexions
  devenaient inutilisables après un changement de clé.
