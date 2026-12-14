### Fixed

- **Stock d'écarts archivé : exigences retrouvées par leur identifiant** (issue #1587). L'archivage
  du rapport cherchait les exigences 10.1 et 10.2 du SMSI par leur code et ne trouvait rien quand un
  code était présent deux fois (ancienne base, reprise de données) : le PDF était alors créé sans
  être rattaché aux exigences ni réservé aux personnes qui ont le droit de le lire. Les exigences
  sont maintenant lues par identifiant (la plus ancienne ligne d'un code), et aucun document n'est
  créé si elles manquent.
