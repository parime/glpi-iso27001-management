### Security

- **Gestion des serveurs : mot de passe des contrôleurs repris au changement de clé de GLPI**
  (PR #1733). Le mot de passe des contrôleurs de gestion (iLO, iDRAC, XClarity, IPMI) est chiffré
  par la clé de GLPI ; sa colonne est désormais déclarée à GLPI, si bien que la commande de
  changement de clé (`glpi:security:change_key`) le rechiffre comme les autres secrets. Sans cela,
  la lecture Redfish échouait après un changement de clé. Si la clé de GLPI a déjà été changée
  depuis l'enregistrement d'un contrôleur, saisissez à nouveau son mot de passe.
