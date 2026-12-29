### Added

- **Prévenir la personne concernée par une fuite de données** (issue #1960, mesures A.5.7 et A.5.17). Un
  nouvel événement « Fuite de données : message à la personne concernée », **désactivé par défaut**, écrit à
  l'utilisateur GLPI lié aux expositions que la surveillance vient de trouver : un seul message par personne,
  dans sa langue, avec la fuite, le site, la date et les types de données. Les consignes changent si des mots
  de passe sont exposés. Une exposition n'est jamais envoyée deux fois, et celles déjà au registre ne partent
  pas à l'activation. Le modèle se modifie dans Configuration > Notifications.
- **Action « Prévenir l'utilisateur »** (issue #1960) dans la liste des expositions, pour envoyer le message à
  la demande, y compris pour les expositions existantes. La date d'envoi est visible dans la liste, sur la
  fiche et dans son historique ; la fiche dit aussi pourquoi une personne ne peut pas être prévenue (aucun
  utilisateur, aucune adresse).

### Changed

- Les **types de données exposées** (issue #1960) sont traduits dans la liste, la fiche et l'onglet des
  utilisateurs.
