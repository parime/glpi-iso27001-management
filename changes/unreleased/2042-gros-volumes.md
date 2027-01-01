### Changed

- **Pages et exports plus rapides dans une grande organisation** (issue #2042) : avec plusieurs milliers de fiches,
  les pages les plus lentes (postes les plus exposés, calendrier de conformité, procédures d'exploitation, registre
  des traitements, contrôle de cohérence, ressources du SMSI, programme d'audit, plans de reprise) lisent leurs
  données par lots au lieu d'une fiche à la fois. Leur contenu ne change pas.
- **Rappels planifiés plus légers** (issue #2042) : une tâche ne relit plus en détail les fiches déjà rappelées ou
  dont l'échéance n'est pas atteinte.

### Fixed

- **Postes les plus exposés et rapport des risques** (issue #2042) : ces deux écrans s'arrêtaient faute de mémoire
  avec plusieurs milliers de postes ou de risques. Le rapport PDF des risques est maintenant mis en page par
  parties, dans un seul fichier ; compter une trentaine de secondes pour 3 000 risques.
