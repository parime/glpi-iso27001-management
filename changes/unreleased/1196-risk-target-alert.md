### Added

- **Courriel quand un plan de traitement se termine sans atteindre le risque cible** (issue #1196,
  suite de l'issue #1182, exigences 6.1.3 et 9.1). Nouvel événement de notification du risque
  « Plan terminé, cible non atteinte », avec son modèle dans les langues du plugin, déclenché par la
  tâche automatique quotidienne `treatmenttarget` selon la même règle que la fiche du risque,
  l'onglet Revues de risque et la carte du tableau de bord (toutes les actions du plan terminées et
  risque résiduel au-dessus de la cible, ou pas réévalué). Destinataires par défaut : propriétaire
  du risque, responsables des actions du plan et personnes du profil « GRC - Gestionnaire des
  risques » dans l'entité du risque ; chacun ne reçoit le courriel que s'il peut lire ce risque. Un
  seul envoi par plan terminé : la mémoire de l'envoi est effacée quand une action est rouverte ou
  que la cible est atteinte. Notification modifiable dans Configuration > Notifications ; aucune
  donnée du risque n'est modifiée.
