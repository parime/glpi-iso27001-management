### Added

- **Biens des clients ou des prestataires externes** (issue #1691, ISO 9001 exigence 8.5.3). Avec
  ISO 9001 active, la rubrique **Qualité (ISO 9001)** a une nouvelle page **Biens d'un client ou d'un
  prestataire externe** : chaque bien confié (matériel, logiciel, document, données) a son
  propriétaire (client ou prestataire : fournisseur de GLPI, ou nom), l'élément du parc GLPI concerné
  s'il y est (le parc n'a pas de champ propriétaire et n'est pas recopié), la date et l'état constaté à
  la réception, la protection convenue, la restitution prévue et faite. L'onglet **Pertes, dommages et
  biens inutilisables** enregistre chaque événement avec la date à laquelle le propriétaire a été
  prévenu (bouton **Propriétaire prévenu** pour la noter plus tard). Un bien ne passe à **Restitué**
  qu'avec sa date de restitution, à **Perdu ou inutilisable** qu'avec l'événement, et dans les deux cas
  qu'une fois le propriétaire prévenu de chaque événement. Une non-conformité se crée depuis le bien,
  rattachée à ISO 9001 (exigence 8.5.3), ou s'y lie ; les preuves se joignent dans l'onglet
  **Documents**. Les fiches des éléments du parc et des fournisseurs ont un onglet qui liste leurs
  biens confiés. Carte de tableau de bord **Biens confiés détenus**. Il faut le droit **Qualité,
  ISO 9001** et l'accès à la norme ; sans ISO 9001 active, rien de nouveau n'apparaît. Un élément ou un
  fournisseur supprimé définitivement laisse le bien au registre, sans lien (le nom du fournisseur est
  gardé). Rien n'est modifié automatiquement.
