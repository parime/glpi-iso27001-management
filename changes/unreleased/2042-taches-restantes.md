### Changed

- **Actions automatiques plus légères** (issue #2042) : rappels des processus métier, des politiques, des écarts, des
  plans de continuité, des équipements à étalonner et des revues d'accès, communications du SMSI, cycles de formation,
  certifications des fournisseurs, CVE du parc, indicateurs et contrôles automatiques lisent leurs données par lots au
  lieu d'une fiche à la fois. Les destinataires et les messages ne changent pas.
- **100 tickets ou rappels par passage au plus** (issue #2042), aussi pour la revue des systèmes d'IA et des
  applications approuvées, les homologations, les qualifications SecNumCloud et les processus métier : la suite est
  traitée aux passages suivants, sans oubli ni doublon, et le journal de l'action automatique indique combien il en
  reste. Un rappel de processus dont c'est le dernier jour n'est jamais remis.
