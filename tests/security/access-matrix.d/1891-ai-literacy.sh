# shellcheck shell=bash
# Issue #1891 : onglet « Formation des utilisateurs » d'un systeme d'IA (front/ailiteracy.form.php) et
# export des personnes a former (front/ailiteracy.export.php). Le nom d'une personne demande la lecture du
# registre, celle des formations et le droit « Lire les resultats nominatifs » : le lecteur de A l'a, le
# gestionnaire de A et le profil general ne l'ont pas et ne voient que des nombres.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ailiteracy.export.php
ALF="$P/ailiteracy.form.php"
ALT='GlpiPlugin%5CGrcmanager%5CAiSystemLiteracy$1'
case $ROLE in
  none)            AL_TAB=non; AL_NAME=non; AL_CSV=403; AL_SAVE=403; AL_ENROL=403 ;;
  reader)          AL_TAB=oui; AL_NAME=oui; AL_CSV=200; AL_SAVE=403; AL_ENROL=403 ;;
  limited|general) AL_TAB=oui; AL_NAME=non; AL_CSV=403; AL_SAVE=302; AL_ENROL=403 ;;
  *)               AL_TAB=oui; AL_NAME=oui; AL_CSV=200; AL_SAVE=302; AL_ENROL=302 ;;
esac
al_tab_a=$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$ALT" "$(id aisystem_1891_A)")
al_tab_b=$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$ALT" "$(id aisystem_1891_B)")
contains "formation IA : onglet du systeme de A" "Utilisateurs IA securite A" $AL_TAB "$al_tab_a"
contains "formation IA : personne de A nommee" "personne-ia-a" $AL_NAME "$al_tab_a"
contains "formation IA : onglet du systeme de B" "Utilisateurs IA securite B" "$SEE_B" "$al_tab_b"
contains "formation IA : personne de B nommee" "personne-ia-b" "$SEE_B" "$al_tab_b"
expect "front/ailiteracy.export.php : systeme de A" $AL_CSV "$(code "$P/ailiteracy.export.php?systems_id=$(id aisystem_1891_A)")"
al_csv=$(body "$P/ailiteracy.export.php")
contains "formation IA : export, personne de A" "personne-ia-a" $AL_NAME "$al_csv"
contains "formation IA : export, personne de B" "personne-ia-b" "$SEE_B" "$al_csv"
al_save="save=1&groups_user[]=$(id group_1891_A)&trainings[]=$(id training_1891_A)&systems_id=$(id aisystem_1891_A)"
expect "front/ailiteracy.form.php : enregistrer sans jeton CSRF" 403 "$(code -g -d "$al_save" "$ALF")"
expect "front/ailiteracy.form.php : enregistrer pour A" $AL_SAVE \
  "$(code -g -d "$al_save&_glpi_csrf_token=$(csrf)" "$ALF")"
expect "front/ailiteracy.form.php : inscrire pour A" $AL_ENROL \
  "$(code -d "enrol=1&trainings_id=$(id training_1891_A)&systems_id=$(id aisystem_1891_A)&_glpi_csrf_token=$(csrf)" "$ALF")"
if [ "$ROLE" = limited ] || [ "$ROLE" = general ] || [ "$ROLE" = reader ]; then
  expect "front/ailiteracy.form.php : enregistrer pour B (autre entite)" 403 \
    "$(code -d "save=1&systems_id=$(id aisystem_1891_B)&_glpi_csrf_token=$(csrf)" "$ALF")"
  expect "front/ailiteracy.export.php : systeme de B (autre entite)" 403 \
    "$(code "$P/ailiteracy.export.php?systems_id=$(id aisystem_1891_B)")"
fi
