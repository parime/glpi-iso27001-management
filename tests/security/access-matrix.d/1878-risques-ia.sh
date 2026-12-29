# shellcheck shell=bash
# Issue #1878 : grille des risques des systemes d'IA (ISO/IEC 23894). Droits du registre des systemes d'IA et
# entite du systeme ; un risque n'est nomme qu'a qui peut le lire (droit des risques et entite).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/aisystemrisk.php
case $ROLE in
  none)   AIG_SEE=403; AIG_SAVE=403 ;;
  reader) AIG_SEE=200; AIG_SAVE=403 ;;
  *)      AIG_SEE=200; AIG_SAVE=302 ;;
esac
AIG_B=403; [ "$ROLE" = admin ] && AIG_B=200
# Le profil general n'a pas le droit du registre des risques.
AIG_RISK=non; case $ROLE in reader|limited|admin) AIG_RISK=oui ;; esac
expect "front/aisystemrisk.php : $ROLE" $AIG_SEE "$(code "$P/aisystemrisk.php")"
expect "front/aisystemrisk.php : grille d'un systeme de A" $AIG_SEE \
  "$(code "$P/aisystemrisk.php?id=$(id aisystem_1878)")"
expect "front/aisystemrisk.php : grille d'un systeme de B" $AIG_B "$(code "$P/aisystemrisk.php?id=$(id aisystem_B)")"
aig_grid=$(body "$P/aisystemrisk.php?id=$(id aisystem_1878)")
contains "grille : le risque de A" "Risque IA grille securite A" $AIG_RISK "$aig_grid"
contains "grille : le risque de B n'est pas nomme" "Risque IA grille securite B" "$SEE_B" "$aig_grid"
aig_aside="set_aside=1&systems_id=$(id aisystem_1878)&topic=A.5&reason=Essai"
expect "front/aisystemrisk.form.php : ouverture directe" 400 "$(code "$P/aisystemrisk.form.php")"
expect "front/aisystemrisk.form.php : ecarter sans jeton CSRF" 403 "$(code -d "$aig_aside" "$P/aisystemrisk.form.php")"
expect "front/aisystemrisk.form.php : ecarter un point d'un systeme de A" $AIG_SAVE \
  "$(code -d "$aig_aside&_glpi_csrf_token=$(csrf)" "$P/aisystemrisk.form.php")"
if [ "$ROLE" != admin ]; then
  expect "front/aisystemrisk.form.php : systeme de B" 403 \
    "$(code -d "set_aside=1&systems_id=$(id aisystem_B)&topic=A.5&reason=Essai&_glpi_csrf_token=$(csrf)" "$P/aisystemrisk.form.php")"
fi
