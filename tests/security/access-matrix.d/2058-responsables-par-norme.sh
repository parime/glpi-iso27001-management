# shellcheck shell=bash
# Issues #2057 et #2058 : page des sites TAPA (front/tapasites.php), lecture seule, et reglages des
# responsables par norme (bloc des roles de la configuration du plugin).
# - TAPA inactive (jeu de donnees) : page refusee a tous, super-admin compris ; active : page ouverte au
#   super-admin ;
# - envois du bloc des roles : refuses sans le droit de modifier la configuration et sans jeton ;
# - normes disponibles : nommees sur le tableau de bord, bouton du reglage reserve a qui peut le modifier.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
TAPA_2057="$BASE/plugins/grcmanager/front/tapasites.php"

standards_2057() {
  local data s
  data="update_active_standards=1&_glpi_csrf_token=$(csrf)"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  code -d "$data" "$P/config.php"
}

expect "sites TAPA : norme inactive, page refusee" 403 "$(code "$TAPA_2057")"

for action_2058 in create_manager_group create_manager_groups save_standard_exception \
  delete_standard_exception test_generic_address; do
  expect "front/config.php : $action_2058 sans jeton CSRF" 403 "$(code -d "$action_2058=1" "$P/config.php")"
  case $ROLE in
    none|reader)
      expect "front/config.php : $action_2058 sans droit de modifier" 403 \
        "$(code -d "$action_2058=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  esac
done

case $ROLE in
  reader|admin)
    EDIT=oui; [ "$ROLE" = reader ] && EDIT=non
    page=$(body "$P/dashboard.php")
    contains "tableau de bord : autres normes disponibles" 'id="grc-available-standards"' oui "$page"
    contains "tableau de bord : bouton du reglage des normes" 'grc-active-standards-config' $EDIT "$page" ;;
esac

if [ "$ROLE" = admin ]; then
  expect "sites TAPA : norme activee" 302 "$(standards_2057 iso27001 gdpr tapa)"
  expect "sites TAPA : page" 200 "$(code "$TAPA_2057")"
  contains "sites TAPA : tableau ou etat vide" 'id="grc-tapa-sites"' oui "$(body "$TAPA_2057")"
  expect "sites TAPA : normes du jeu de donnees remises" 302 "$(standards_2057 iso27001 gdpr)"
fi
