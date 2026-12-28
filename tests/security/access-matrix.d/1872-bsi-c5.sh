# shellcheck shell=bash
# Issue #1872 : registre BSI C5, sous-page de Reglementations. Un critere appartient au registre de son
# entite (lecture et modification par entite, fiche et tableau). A est cliente, B prestataire : seul le
# registre de B contient les sous-criteres AM-07.01B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/c5requirement.php front/c5requirement.export.php?format=csv \
  front/c5requirement.export.php?format=pdf "front/c5requirement.form.php?id=$(id c5_A)"
case $ROLE in
  none)
    expect "critere C5 de A, sans droit" 403 "$(code "$P/c5requirement.form.php?id=$(id c5_A)")"
    expect "etats C5 sans droit" 403 \
      "$(code -d "save_statuses=1&statuses[$(id c5_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
    expect "roles C5 sans droit" 403 \
      "$(code -d "update_c5_entities=1&c5_role[$(id c5_entity_A)]=provider&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  reader)
    expect "etats C5 en lecture" 403 \
      "$(code -d "save_statuses=1&statuses[$(id c5_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
    contains "registre C5 : aucun enregistrement en lecture" 'name="save_statuses"' non "$(body "$P/c5requirement.php")"
    ;;
  limited|admin)
    expect "critere C5, entite A" 200 "$(code "$P/c5requirement.form.php?id=$(id c5_A)")"
    expect "critere C5, entite B" "$DENY" "$(code "$P/c5requirement.form.php?id=$(id c5_B)")"
    expect "modifier un critere C5 de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id c5_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
    expect "etats C5 de B par le tableau : fiche ignoree si interdite" 302 \
      "$(code -d "save_statuses=1&statuses[$(id c5_B)]=in_progress&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
    contains "export C5 : registre de B" "AM-07.01B" "$SEE_B" \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/c5requirement.export.php?format=csv&entities_id=$(id c5_entity_B)")"
    ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin (donc a tous les profils, dont le droit
# est plus faible), puis la selection du jeu de donnees est remise. Seul le super-admin peut la changer.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  c5_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  c5_frameworks() { # referentiels actifs
    local data key
    data="update_frameworks=1&_glpi_csrf_token=$(csrf)"
    for key in "$@"; do data="$data&frameworks%5B%5D=$key"; done
    code -d "$data" "$P/config.php"
  }
  contains "selection des referentiels lue : BSI C5 coche" bsi_c5 oui "$c5_selection"
  # shellcheck disable=SC2046 # cles sans espace, une par argument
  expect "desactiver BSI C5" 302 "$(c5_frameworks $(grep -vx bsi_c5 <<< "$c5_selection"))"
  for c5_page in c5requirement.php "c5requirement.export.php?format=csv" "c5requirement.export.php?format=pdf" \
    "c5requirement.form.php?id=$(id c5_A)" "c5requirement.form.php?id=$(id c5_B)"; do
    expect "BSI C5 desactive : $c5_page refusee" 403 "$(code "$P/$c5_page")"
  done
  expect "BSI C5 desactive : etats refuses" 403 \
    "$(code -d "save_statuses=1&statuses[$(id c5_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
  expect "BSI C5 desactive : modification refusee" 403 \
    "$(code -d "update=1&id=$(id c5_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/c5requirement.form.php")"
  # shellcheck disable=SC2086
  expect "remettre la selection des referentiels" 302 "$(c5_frameworks $c5_selection)"
  expect "BSI C5 remis : registre ouvert" 200 "$(code "$P/c5requirement.php")"
fi
