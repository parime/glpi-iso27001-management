### Added

- **Disponibilité et capacité par service** (issue #1900, ISO/IEC 20000-1, articles 8.4.3 et 8.7.1 ;
  mesures A.8.6 et A.8.14). Un service est une application de GLPI : nouvel onglet « Disponibilité et
  capacité » sur sa fiche, sans second registre ni entrée de menu, quand le référentiel ISO/IEC 20000-1
  est activé. **Disponibilité** : objectif, heures de service reprises d'un calendrier de GLPI (plages et
  fermetures), journal des arrêts, planifiés ou non, reliés à un ticket ou à un changement de
  l'application. La formule est écrite à l'écran : les arrêts planifiés sortent du temps convenu, ceux
  hors des heures de service ne comptent pas, ceux qui se chevauchent comptent une fois. Un mois reste
  « inconnu » tant que personne ne l'a confirmé, jamais 100 % ; une fois confirmé, ses chiffres et son
  objectif sont figés, et un arrêt modifié ensuite demande de le confirmer de nouveau. Le taux lu dans un
  outil de supervision peut aussi être saisi, avec sa source. **Capacité** : ressources (personnes,
  stockage, réseau, licences lues dans GLPI...), mesures datées, seuil d'alerte, date de saturation
  estimée par la tendance, action prévue et changement lié, revue périodique rappelée dans Mon espace GRC.
  Tableau des services et deux indicateurs dans la page des référentiels, preuves automatiques sur A.8.6
  et A.8.14, deux cartes de tableau de bord (« Services sous leur objectif de disponibilité »,
  « Ressources de service proches de la saturation »). Période affichée, seuils et délais se règlent dans
  Configuration > Plugins > GRC Manager, onglet Référentiels. Aucune connexion à un outil externe.
