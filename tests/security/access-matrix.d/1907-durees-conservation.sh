# shellcheck shell=bash
# Issue #1907 : durees de conservation et donnees GLPI a echeance. Droit « Protection des donnees
# personnelles » et entite de chaque ligne ; un document a echeance n'est nomme qu'a qui peut le lire
# (droit des documents et entite). Seule une exception s'enregistre, jamais une modification du document.
# Pages : front/retentionrule.php, front/retentionexception.form.php, front/config.php (reglage).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/retentionrule.php
RR="$P/retentionrule.php"
RE="$P/retentionexception.form.php"
rr_see=oui; rr_get=200; rr_doc=non; rr_write=302; rr_form=302
case $ROLE in
  none|general)  rr_see=non; rr_get=403; rr_write=403; rr_form=403 ;;
  reader)        rr_write=403 ;;
  limited|admin) rr_doc=oui ;;
esac
rr_list=$(curl -s -c "$JAR" -b "$JAR" "$RR")
contains "durees de conservation : ligne commune" "Conservation commune securite" $rr_see "$rr_list"
contains "durees de conservation : ligne de A" "Conservation securite A" $rr_see "$rr_list"
contains "durees de conservation : ligne de B" "Conservation securite B" "$SEE_B" "$rr_list"
contains "durees de conservation : aucun document sans ligne choisie" "Document echu securite" non "$rr_list"
expect "front/retentionrule.php : ligne de A" $rr_get "$(code "$RR?rule=$(id retention_A)")"
expect "front/retentionrule.php : ligne de B" "$DENY" "$(code "$RR?rule=$(id retention_B)")"
rr_due=$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)")
contains "donnees a echeance : document de A" "Document echu securite A" $rr_doc "$rr_due"
contains "donnees a echeance : document de B" "Document echu securite B" "$SEE_B" "$rr_due"
contains "donnees a echeance : document de B designe dans l'adresse" "Document echu securite B" "$SEE_B" \
  "$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)&except=$(id retention_doc_B)")"
rr_except() { # action, document, motif
  code -d "$1=1&rule=$(id retention_root)&itemtype=Document&items_id=$2&reason_type=litigation&reason=$3&_glpi_csrf_token=$(csrf)" "$RE"
}
expect "front/retentionexception.form.php : sans envoi, retour a la page" $rr_form "$(code "$RE")"
expect "front/retentionexception.form.php : exception sur le document de A" $rr_write \
  "$(rr_except save "$(id retention_doc_A)" MotifSecuriteA)"
expect "front/retentionexception.form.php : exception sans jeton CSRF" 403 \
  "$(code -d "save=1&itemtype=Document&items_id=$(id retention_doc_A)&reason=x" "$RE")"
if [ "$ROLE" = limited ]; then
  rr_due=$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)")
  contains "exception enregistree : le document de A quitte la liste" "Document echu securite A" non "$rr_due"
  contains "exception enregistree : motif affiche" "MotifSecuriteA" oui \
    "$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)&view=exceptions")"
  expect "front/retentionexception.form.php : document de B, refuse sans le nommer" 302 \
    "$(rr_except save "$(id retention_doc_B)" MotifInterdit1907)"
  contains "exception sur le document de B : message sans son nom" "Document echu securite B" non \
    "$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)")"
fi
contains "exception sur le document de B : jamais enregistree" "MotifInterdit1907" non \
  "$(curl -s -c "$JAR" -b "$JAR" "$RR?rule=$(id retention_root)&view=exceptions")"
expect "front/retentionexception.form.php : exception de A retiree" $rr_write \
  "$(rr_except remove "$(id retention_doc_A)" "")"
rr_rule() { # ligne, action
  code -d "$2=1&id=$1&name=Conservation+securite+$3&duration_value=5&duration_unit=year&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
expect "front/config.php : modifier la duree de A" $rr_write "$(rr_rule "$(id retention_A)" update_retention_rule A)"
expect "front/config.php : modifier la duree de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
  "$(rr_rule "$(id retention_B)" update_retention_rule B)"
if [ "$ROLE" != admin ]; then
  expect "front/config.php : retirer la ligne de B" 403 "$(rr_rule "$(id retention_B)" purge_retention_rule B)"
  expect "front/config.php : retirer la ligne commune" 403 "$(rr_rule "$(id retention_root)" purge_retention_rule x)"
fi
case $ROLE in none|general|reader)
  expect "front/config.php : charger le jeu de depart sans le droit" 403 \
    "$(code -d "load_retention_starter=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
