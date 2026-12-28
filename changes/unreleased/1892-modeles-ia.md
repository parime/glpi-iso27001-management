### Added

- **Modèles et jeux de données des systèmes d'IA** (issue #1892). Deux nouvelles vues, à côté du registre des
  systèmes d'IA. Un **modèle** a une origine, une licence, un fournisseur et un logiciel de GLPI, et ses
  versions avec leurs dates de production et de fin d'utilisation. Chaque version reçoit ses vérifications et
  ses validations : critères, résultat, document justificatif, personne qui se prononce. Un résultat enregistré
  ne se modifie et ne se supprime plus ; on le corrige en en ajoutant un autre. Un **jeu de données** décrit sa
  provenance, sa version, les contrôles de qualité et de biais réalisés, et renvoie au traitement du registre
  RGPD pour la base légale. Un même modèle ou jeu de données sert à plusieurs systèmes : on les relie sous la
  fiche du système d'IA, sans nouvel onglet. Un élément que la personne ne peut pas lire n'y est pas nommé.
  Deux nouvelles règles dans les contrôles de cohérence : système d'IA approuvé sans version de modèle
  validée, jeu de données personnelles sans traitement lié. Preuve en nombres sur les mesures A.5.9, A.5.34 et
  A.8.29, liens depuis les groupes A.4, A.6 et A.7 de l'ISO/IEC 42001. Origines et usages des jeux de données
  à compléter dans la configuration du plugin, onglet du parc.
