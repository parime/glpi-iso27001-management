# shellcheck shell=bash
# Issue #1886 : registre Swift CSCF, sous-page de Reglementations. Une exigence appartient au
# registre de son entite (lecture et modification par entite, fiche et tableau). A et B sont suivies.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/swiftrequirement.php front/swiftrequirement.export.php?format=csv \
  front/swiftrequirement.export.php?format=pdf "front/swiftrequirement.form.php?id=$(id swift_A)"
case $ROLE in
  none)
    expect "exigence Swift de A, sans droit" 403 "$(code "$P/swiftrequirement.form.php?id=$(id swift_A)")"
    expect "etats Swift sans droit" 403 \
      "$(code -d "save_statuses=1&statuses[$(id swift_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "architectures Swift sans droit" 403 \
      "$(code -d "update_swift_entities=1&swift_architecture[$(id swift_entity_A)]=A1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "campagne Swift sans droit" 403 \
      "$(code -d "update_swift_campaign=1&swift_opening_day=1&swift_opening_month=7&swift_closing_day=31&swift_closing_month=12&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "attestation Swift sans droit" 403 \
      "$(code -d "save_attestation=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "classement Swift verifie, sans droit" 403 \
      "$(code -d "confirm_levels=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    ;;
  reader)
    expect "classement Swift verifie, en lecture" 403 \
      "$(code -d "confirm_levels=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "attestation Swift en lecture" 403 \
      "$(code -d "save_attestation=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    contains "attestation Swift : aucun enregistrement en lecture" 'name="save_attestation"' non "$(body "$P/swiftrequirement.php")"
    expect "etats Swift en lecture" 403 \
      "$(code -d "save_statuses=1&statuses[$(id swift_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    contains "registre Swift : aucun enregistrement en lecture" 'name="save_statuses"' non "$(body "$P/swiftrequirement.php")"
    ;;
  limited|admin)
    expect "exigence Swift, entite A" 200 "$(code "$P/swiftrequirement.form.php?id=$(id swift_A)")"
    expect "exigence Swift, entite B" "$DENY" "$(code "$P/swiftrequirement.form.php?id=$(id swift_B)")"
    expect "modifier une exigence Swift de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id swift_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "etats Swift de B par le tableau : fiche ignoree si interdite" 302 \
      "$(code -d "save_statuses=1&statuses[$(id swift_B)]=in_progress&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "attestation Swift de A" 302 \
      "$(code -d "save_attestation=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "attestation Swift de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "save_attestation=1&entities_id=$(id swift_entity_B)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "classement Swift de A verifie" 302 \
      "$(code -d "confirm_levels=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    expect "classement Swift de B verifie" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "confirm_levels=1&entities_id=$(id swift_entity_B)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
    # Registre de B demande sans y avoir acces : ignore, celui de A s'ouvre.
    contains "registre Swift de B ouvert" "format=csv&amp;entities_id=$(id swift_entity_B)\"" "$SEE_B" \
      "$(body "$P/swiftrequirement.php?entities_id=$(id swift_entity_B)")"
    ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin (donc a tous les profils, dont le droit
# est plus faible), puis la selection du jeu de donnees est remise. Seul le super-admin peut la changer.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  swift_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  swift_frameworks() { # referentiels actifs
    local data key
    data="update_frameworks=1&_glpi_csrf_token=$(csrf)"
    for key in "$@"; do data="$data&frameworks%5B%5D=$key"; done
    code -d "$data" "$P/config.php"
  }
  contains "selection des referentiels lue : Swift CSCF coche" swift_cscf oui "$swift_selection"
  # shellcheck disable=SC2046 # cles sans espace, une par argument
  expect "desactiver Swift CSCF" 302 "$(swift_frameworks $(grep -vx swift_cscf <<< "$swift_selection"))"
  for swift_page in swiftrequirement.php "swiftrequirement.export.php?format=csv" "swiftrequirement.export.php?format=pdf" \
    "swiftrequirement.form.php?id=$(id swift_A)" "swiftrequirement.form.php?id=$(id swift_B)"; do
    expect "Swift CSCF desactive : $swift_page refusee" 403 "$(code "$P/$swift_page")"
  done
  expect "Swift CSCF desactive : etats refuses" 403 \
    "$(code -d "save_statuses=1&statuses[$(id swift_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
  expect "Swift CSCF desactive : attestation refusee" 403 \
    "$(code -d "save_attestation=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
  expect "Swift CSCF desactive : classement refuse" 403 \
    "$(code -d "confirm_levels=1&entities_id=$(id swift_entity_A)&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
  expect "Swift CSCF desactive : modification refusee" 403 \
    "$(code -d "update=1&id=$(id swift_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/swiftrequirement.form.php")"
  # shellcheck disable=SC2086
  expect "remettre la selection des referentiels" 302 "$(swift_frameworks $swift_selection)"
  expect "Swift CSCF remis : registre ouvert" 200 "$(code "$P/swiftrequirement.php")"
fi
