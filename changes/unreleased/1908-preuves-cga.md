### Added

- **L'audit de configuration de GLPI comme preuve** (issue #1908). Quand le plugin Configuration GLPI
  Auto (1.30.0 ou plus récent) est actif, son dernier audit s'affiche sur les fiches des mesures de
  l'Annexe A qui portent sur GLPI lui-même : date de l'audit, note de durcissement, contrôles réussis,
  à surveiller ou en échec avec la date du début de l'échec, dérive par rapport au Blueprint sur A.8.9
  et A.8.32, lien vers la page d'audit. Par défaut : A.5.9, A.5.17, A.5.18, A.8.2, A.8.5, A.8.7, A.8.8,
  A.8.9, A.8.15, A.8.31 et A.8.32. Un audit de plus de 30 jours (réglable) est affiché comme expiré et
  ne compte plus comme preuve. Un contrôle critique en échec à deux audits de suite propose un écart :
  une non-conformité pré-remplie, à relire puis à enregistrer, jamais créée automatiquement ; l'écart
  ouvert est ensuite cité à la place de la proposition. Réglages dans la configuration du plugin, onglet
  Connecteurs : activation, durée de validité, mesures couvertes par chaque contrôle. Lecture seule :
  rien n'est modifié dans Configuration GLPI Auto. La preuve révèle les faiblesses de GLPI, elle n'est
  donc montrée qu'aux profils qui peuvent ouvrir cette page d'audit. Sans le plugin, rien ne change.
