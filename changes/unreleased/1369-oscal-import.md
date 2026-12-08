### Added

- **Import d'un catalogue OSCAL en référentiel personnalisé** (issue #1369, suite de l'export de #884) :
  le bloc d'import des référentiels personnalisés (Configuration > Plugins > GRC Manager, onglet
  Référentiels) accepte un catalogue OSCAL 1.2.3 du NIST en JSON, à côté du CSV. Le fichier est
  validé contre le schéma officiel avant toute lecture (un catalogue non conforme est refusé sans
  rien enregistrer) ; groupes en thèmes, mesures en exigences (libellé ou identifiant, intitulé,
  énoncé, liens vers l'Annexe A). Même aperçu et même confirmation que le CSV, réimport rapproché par
  code sans doublon, taille, profondeur et nombre de mesures bornés, texte importé toujours échappé,
  import tracé dans le journal d'audit. Un export OSCAL du plugin se réimporte à l'identique.

### Fixed

- Import d'un référentiel personnalisé : un fichier sans aucune ligne valide ne propose plus, pour une
  nouvelle version, de retirer toutes les exigences existantes.
