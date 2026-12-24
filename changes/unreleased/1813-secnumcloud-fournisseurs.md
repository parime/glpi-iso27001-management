### Added

- **Qualification SecNumCloud des fournisseurs, avec alerte avant échéance** (issue #1813). Quand le
  référentiel SecNumCloud est activé, l'onglet Sécurité d'un fournisseur gagne un cadre
  **Qualification SecNumCloud** : case « Prestataire qualifié SecNumCloud », date de fin de la
  qualification et service qualifié. Un badge donne l'état (non qualifié, date de fin manquante,
  valide, bientôt échue, échue). Une tâche automatique quotidienne ouvre un ticket dans l'entité du
  fournisseur 90 jours avant la date de fin, ou dès qu'elle est passée, une seule fois par échéance
  tant que le ticket reste ouvert ; changer la date de fin réarme l'alerte. Le cadre renvoie aux
  points à vérifier chez un prestataire qualifié. Écriture réservée au droit de modification des
  risques fournisseurs, dans les entités visibles, avec jeton CSRF et journal d'audit.
