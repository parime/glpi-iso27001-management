### Added

- **Responsable d'une compétence** (issue #834, article 7.2). La fiche d'une compétence a un champ « Responsable ». La
  notification « Écarts de compétence sans formation planifiée » propose le destinataire « Responsable de la
  compétence » (à ajouter : rien de nouveau n'est envoyé par défaut). Il ne reçoit que les écarts sur ses compétences
  et dans les entités qu'il peut lire. Sans responsable désigné : celui de la préparation à la certification, sinon
  celui de l'audit cible.
- **Programme des tests de reprise en CSV** (issue #834, A.5.30) : une ligne par processus métier, avec la couverture par
  année, le dernier test et la prochaine échéance.
- Carte de tableau de bord « Processus métier dont le dernier test de reprise a dépassé le RPO » (issue #834), à côté
  de celle du RTO. Elle n'est pas ajoutée aux tableaux de bord existants.

### Changed

- **Licences affectées à des utilisateurs, sous GLPI 12** (issue #834, A.5.32). Une licence expirée ou bientôt échue
  encore affectée à une personne est signalée, même sans installation. Pour les postes, les appareils d'une personne
  affectée comptent ensemble pour un seul. Seul le nombre de personnes est affiché. Rien ne change sous GLPI 11.
- Registre des procédures d'exploitation en PDF : « Revue faite par » au lieu de « Relecteur » dans l'historique des revues.
- Traductions : ancienne aide du constat de surdéploiement retirée, elle ne servait plus.
