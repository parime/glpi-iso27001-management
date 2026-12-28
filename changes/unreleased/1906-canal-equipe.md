### Added

- **Événements de GRC dans un canal d'équipe** (issue #1906). Dans la configuration du plugin, onglet
  Général, saisissez l'adresse e-mail d'un canal (Microsoft Teams, par exemple) et cochez les événements
  à y envoyer : incident de sécurité qualifié, risque au-dessus de l'appétence, indicateur de risque en
  alerte, preuve à renouveler, non-conformité ouverte, approbation de la déclaration d'applicabilité ou
  d'une politique demandée. Le message donne seulement l'événement, le type, l'identifiant, le niveau ou
  l'état et le lien ; le titre est une option. Rien n'est envoyé par défaut, y compris après une mise à
  jour. Les incidents avec violation de données personnelles ou liés à un signalement, les exercices et
  les registres sensibles sont exclus. L'envoi passe par les notifications de GLPI, car GLPI ne laisse
  pas un plugin ajouter ses types d'objets aux webhooks.
