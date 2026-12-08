### Added

- **Export OSCAL du catalogue, de la SoA et des résultats des tests** (issue #884, clause 7.5) : bouton
  **Exporter en OSCAL** sur GRC > Mesures de sécurité (SoA) (liste des mesures et cadrage de la SoA) et sur les
  tests d'efficacité. Fichiers JSON au format OSCAL 1.1.3 du NIST, lus par d'autres outils de GRC :
  catalogue des mesures (Annexe A et référentiels activés, intégrés ou personnalisés, avec leurs
  correspondances vers l'Annexe A), profil (mesures retenues dans la SoA), plan de sécurité du système
  (applicabilité, justification, état de mise en œuvre, motifs de sélection et détail des exclusions de
  chaque mesure) et résultats d'évaluation (une observation par test d'efficacité, un constat par mesure
  testée). Seulement les codes et intitulés affichés par le plugin, jamais le texte des normes ; SoA de
  l'entité active, droit de lecture de la SoA, chaque export tracé dans le journal d'audit. Chaque
  document est validé dans les tests contre les schémas JSON officiels du NIST.
