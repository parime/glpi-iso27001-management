### Added

- **Tests automatiques d'une mesure** (issue #1440, clause 9.1, A.5.36) : nouvel onglet « Tests
  automatiques » sur chaque mesure de l'Annexe A. Un test lit un indicateur de risque (KRI) déjà
  relevé par GRC (recherche enregistrée de GLPI, donnée d'un connecteur ou saisie) et échoue quand
  l'indicateur est au rouge, à l'orange ou au rouge, ou quand sa valeur atteint un seuil propre au
  test.
  - Relevé quotidien par l'action automatique « controlautotest » (l'indicateur est relevé d'abord
    s'il ne l'a pas été dans la journée) ; un résultat par jour, réussi, en échec ou non mesuré,
    conservé avec la valeur et la condition appliquée : preuve de surveillance de la mesure.
  - Échec : notification « Test automatique d'une mesure en échec » au responsable du plan de test,
    puis « ... toujours en échec » au groupe RSSI après N jours (7 par défaut, réglable dans l'onglet
    « Mesures, audits et preuves » de la configuration, 0 : jamais).
  - Aucune correction automatique : ticket (groupe RSSI, catégorie sécurité) et non-conformité
    (rattachée à la mesure, visible dans « Ce qui bloque cette mesure ») seulement sur clic.
  - Droits : aucune recherche enregistrée n'est exécutée par le test lui-même, il lit la valeur
    relevée par le KRI avec les droits de la personne qui l'a choisie ; créer ou régler un test exige
    de pouvoir modifier la mesure et voir l'indicateur ; la valeur n'est montrée qu'à qui voit
    l'indicateur.
