# shellcheck shell=bash
# Issue #882 : blocs conditionnels d'une politique. L'outil d'insertion n'est propose qu'a qui peut
# modifier la politique ; un profil en lecture seule ne voit que la fiche.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader)
    page=$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicy$main' "$(id policy_A)")
    contains "politique en lecture : pas d'insertion de bloc conditionnel" 'id="grc-policy-condition-insert"' non "$page" ;;
  admin)
    page=$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicy$main' "$(id policy_A)")
    contains "politique modifiable : insertion de bloc conditionnel" 'id="grc-policy-condition-insert"' oui "$page" ;;
esac
