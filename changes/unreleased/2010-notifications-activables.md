### Fixed

- **Notifications du plugin de nouveau réglables depuis leur fiche** (issue #2010). Dans Configuration >
  Notifications, le champ « Type » des notifications et des modèles du plugin était vide et GLPI refusait
  l'enregistrement. Elles peuvent maintenant être activées, désactivées, renommées et adressées à d'autres
  destinataires. Aucune notification ne change d'état à la mise à jour : celles qui sont livrées
  désactivées le restent.
- **Alertes d'accès au module des incidents : fiche complète** (issue #2010). Les deux notifications
  « Accès aux incidents de sécurité modifiés » et « Module des incidents de sécurité désactivé »
  n'avaient pas d'onglet principal : leur fiche permet maintenant de les activer ou de les désactiver.
