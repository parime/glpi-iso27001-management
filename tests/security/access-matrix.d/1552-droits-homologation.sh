# shellcheck shell=bash
# Issue #1552 : le contenu du dossier d'homologation de A (setup.d/0547-accreditation.php, lie au risque
# « Risque securite » de A, lui-meme lie a une mesure de A) ne reprend un risque qu'avec le droit de la
# rubrique Risques :
# - iso-general (droit commun du plugin, sans le droit Risques) : onglet « Contenu du dossier » sans le
#   titre du risque (ni dans les risques, ni dans les mesures, ni dans les risques acceptes) ;
# - lecteur, gestionnaire et super-admin (droit Risques) : titre du risque affiche.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
acc_contents() { tab 'GlpiPlugin%5CGrcmanager%5CAccreditation' 'GlpiPlugin%5CGrcmanager%5CAccreditation$1' "$(id accreditation_A)"; }
case $ROLE in
  general)
    contains "homologation sans droit Risques : titre du risque cache" "Risque securite" non "$(acc_contents)" ;;
  reader|limited|admin)
    contains "homologation avec le droit Risques : titre du risque" "Risque securite" oui "$(acc_contents)" ;;
esac
