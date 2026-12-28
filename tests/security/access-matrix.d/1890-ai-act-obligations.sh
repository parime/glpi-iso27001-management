# shellcheck shell=bash
# Issue #1890 : onglet « Obligations AI Act » d'un systeme d'IA a haut risque et son enregistrement
# (front/aisystemobligation.form.php). Droits et entite de la fiche du systeme ; refus pour un systeme qui
# n'est pas a haut risque.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
AOF="$P/aisystemobligation.form.php"
AOT='GlpiPlugin%5CGrcmanager%5CAiSystemObligation$1'
case $ROLE in
  none)   AO_TAB=non; AO_SAVE=403 ;;
  reader) AO_TAB=oui; AO_SAVE=403 ;;
  *)      AO_TAB=oui; AO_SAVE=302 ;;
esac
contains "obligations AI Act : onglet du systeme de A" "Justification obligations securite A" $AO_TAB \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$AOT" "$(id aisystem_1890_A)")"
contains "obligations AI Act : onglet du systeme de B" "Justification obligations securite B" "$SEE_B" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$AOT" "$(id aisystem_1890_B)")"
contains "obligations AI Act : aucun onglet a risque minimal" "grc-ai-obligations" non \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' "$AOT" "$(id aisystem_1890_min)")"
ao_save="save=1&log_months=12&systems_id=$(id aisystem_1890_A)"
expect "front/aisystemobligation.form.php : enregistrer sans jeton CSRF" 403 "$(code -d "$ao_save" "$AOF")"
expect "front/aisystemobligation.form.php : enregistrer pour A" $AO_SAVE \
  "$(code -d "$ao_save&_glpi_csrf_token=$(csrf)" "$AOF")"
expect "front/aisystemobligation.form.php : systeme a risque minimal" 403 \
  "$(code -d "save=1&systems_id=$(id aisystem_1890_min)&_glpi_csrf_token=$(csrf)" "$AOF")"
if [ "$ROLE" != admin ]; then
  expect "front/aisystemobligation.form.php : enregistrer pour B (autre entite)" 403 \
    "$(code -d "save=1&log_months=12&systems_id=$(id aisystem_1890_B)&_glpi_csrf_token=$(csrf)" "$AOF")"
fi
