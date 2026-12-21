### Added

- **Évaluation qualité des fournisseurs** (issue #1507, lot 7, ISO 9001 exigence 8.4). Avec ISO 9001
  active, la fiche d'un fournisseur de GLPI a un onglet **Qualité**, à côté de l'onglet **Sécurité**
  (questionnaires et risques fournisseurs, inchangés) : pas de nouveau registre. Chaque évaluation
  (sélection d'un nouveau fournisseur, réévaluation périodique ou après un événement) note cinq
  critères qualité de 1 à 4 (conformité des livraisons, respect des délais, réactivité, traitement des
  réclamations, management de la qualité du fournisseur), calcule un score sur 100 et enregistre la
  décision de l'évaluateur (approuvé, approuvé sous conditions, non approuvé), ses conditions ou son
  motif, obligatoires hors approbation, et la prochaine réévaluation (un an par défaut). La nouvelle
  page **Évaluations qualité des fournisseurs** de la rubrique **Qualité (ISO 9001)** liste la
  dernière décision de chaque fournisseur, avec un compteur par statut (non approuvé, réévaluation en
  retard ou bientôt due, à jour). Il faut le droit **Qualité, ISO 9001**, l'accès à la norme et la
  lecture des fournisseurs ; sans ISO 9001 active, rien de nouveau n'apparaît. Un fournisseur supprimé
  définitivement emporte ses évaluations. Rien n'est modifié automatiquement.
