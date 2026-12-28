# shellcheck shell=bash
# Issue #1907, lot 2 : effacement des donnees a echeance. Proces-verbal lu avec le droit du registre RGPD et
# l'entite de l'operation ; preparer ou executer demande le droit dedie, que seul le gestionnaire de A a ici
# (le super-admin ne l'a pas). Rien n'est efface : la ligne utilisee n'est pas validee.
# Pages : front/retentiondisposal.php, front/retentiondisposal.form.php, front/config.php (reglage).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
RD="$P/retentiondisposal.php"
RX="$P/retentiondisposal.form.php"
rd_get=200; rd_see=oui; rd_post=403; rd_config=302
case $ROLE in
  none|general) rd_get=403; rd_see=non; rd_config=403 ;;
  reader)       rd_config=403 ;;
  limited)      rd_post=302 ;;
esac
expect "front/retentiondisposal.php : proces-verbal de A" $rd_get "$(code "$RD?id=$(id disposal_A)")"
expect "front/retentiondisposal.php : proces-verbal de B" "$DENY" "$(code "$RD?id=$(id disposal_B)")"
expect "front/retentiondisposal.php : operation inexistante" 403 "$(code "$RD?id=99999999")"
rd_list=$(curl -s -c "$JAR" -b "$JAR" "$P/retentionrule.php")
contains "proces-verbaux d'effacement : celui de A" "Effacement securite A" $rd_see "$rd_list"
contains "proces-verbaux d'effacement : celui de B" "Effacement securite B" "$SEE_B" "$rd_list"
rd_config() { # valeur
  code -d "update_retention_disposal=1&disposal_enabled=$1&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
expect "front/config.php : autoriser l'effacement" $rd_config "$(rd_config 1)"
expect "front/retentiondisposal.form.php : preparer un apercu" $rd_post \
  "$(code -d "prepare=1&rule=$(id retention_root)&start=0&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : executer le proces-verbal de A" $rd_post \
  "$(code -d "execute=1&confirm=1&id=$(id disposal_A)&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : executer l'operation de B" 403 \
  "$(code -d "execute=1&confirm=1&id=$(id disposal_B)&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : sans jeton CSRF" 403 \
  "$(code -d "prepare=1&rule=$(id retention_root)" "$RX")"
if [ "$ROLE" = limited ]; then
  expect "front/retentiondisposal.form.php : preparer sur la ligne de B" 403 \
    "$(code -d "prepare=1&rule=$(id retention_B)&start=0&_glpi_csrf_token=$(csrf)" "$RX")"
  contains "effacement refuse : le document de A reste a echeance" "Document echu securite A" oui \
    "$(curl -s -c "$JAR" -b "$JAR" "$P/retentionrule.php?rule=$(id retention_root)")"
fi
expect "front/config.php : interdire de nouveau l'effacement" $rd_config "$(rd_config "")"
