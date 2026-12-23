### Changed

- **Vulnérabilités du parc : nombre maximal de machines liées à un ticket réglable** (demande d'un
  utilisateur, mesure A.8.8). Nouveau champ « Machines liées à un ticket, au plus » dans le bloc
  « Vulnérabilités du parc » de la configuration, à côté des seuils des tickets automatiques :
  50 par défaut (comportement inchangé), de 1 à 500. Le ticket indique toujours le nombre total de
  machines touchées ; au-delà de la limite, les autres machines restent sur la page Vulnérabilités
  du parc. Un ancien envoi du formulaire sans le champ garde la valeur enregistrée. Les machines
  corrigées restent liées au ticket.
