### Added

- **Satisfaction des clients** (issue #1507, lot 6, ISO 9001 exigence 9.1.2). Nouvelle page de la
  rubrique **Qualité (ISO 9001)** : enquêtes de satisfaction (période, questionnaires envoyés,
  répondants, note moyenne sur 5), réclamations, compliments et suggestions, avec le client ou
  segment, la date, le ticket de GLPI au besoin, l'analyse et les actions décidées, le responsable et,
  pour une réclamation, la date de réponse au client. Le statut (à analyser, analysé, clos) est choisi
  par l'utilisateur : l'analyse est exigée dès « analysé », une réclamation ne se clôt pas sans
  réponse au client. **Créer la non-conformité** crée une non-conformité rattachée à ISO 9001
  (exigence 9.1.2), une seule fois, ou une non-conformité existante peut être liée. Au-dessus de la
  liste, sur 3 à 24 mois : retours par type, note moyenne des enquêtes pondérée par les répondants,
  retours à analyser, réclamations non closes. Les **enquêtes de satisfaction des tickets de GLPI**
  sont lues directement, sans système parallèle (droit **Statistiques** de GLPI, entités de la
  session) : envoyées, réponses et taux de réponse, note moyenne ramenée sur 5, satisfaits et
  insatisfaits ; **Enregistrer ces résultats** ouvre une enquête préremplie pour les garder comme
  preuve. Carte **Retours clients à analyser** pour le tableau de bord. Sans le droit de la rubrique,
  l'accès à ISO 9001 ou la norme active, rien n'apparaît.
