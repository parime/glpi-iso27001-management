# shellcheck shell=bash
# Issue #1447 : analyses d'infrastructure as code importees (securite du code). Page et onglet : droit
# du plugin ET lecture des applications, constats des applications visibles (entite) seulement ;
# import et effacement : mise a jour du plugin en plus.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none|general) IAC_TAB=non ;;
  *)            IAC_TAB=oui ;;
esac
iac_tab() {
  tab Appliance 'GlpiPlugin%5CGrcmanager%5CCodeSecurity$1' "$(id "appliance_$1")"
}
contains "onglet Securite du code : constat IaC de A" "Constat IaC securite A" $IAC_TAB "$(iac_tab A)"
contains "onglet Securite du code : constat IaC de B" "Constat IaC securite B" $SEE_B "$(iac_tab B)"
if [ "$ROLE" = reader ]; then
  contains "securite du code : constat IaC de A" "Constat IaC securite A" oui "$(body "$P/codesecurity.php")"
  contains "securite du code : aucun constat IaC de B" "Constat IaC securite B" non "$(body "$P/codesecurity.php")"
  expect "front/codesecurity.php : import IaC en lecture seule" 403 \
    "$(code -d "import_iac=1&appliances_id=$(id appliance_A)&_glpi_csrf_token=$(csrf)" "$P/codesecurity.php")"
  expect "front/codesecurity.php : effacement IaC en lecture seule" 403 \
    "$(code -d "delete_iac=1&appliances_id=$(id appliance_A)&tool=kics&_glpi_csrf_token=$(csrf)" "$P/codesecurity.php")"
fi
