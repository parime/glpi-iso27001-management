# shellcheck shell=bash
# Issue #1884 : registre Cyber Essentials, sous-page de Reglementations. Une exigence appartient au
# registre de son entite (lecture et modification par entite, fiche et tableau). A et B sont suivies.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/cerequirement.php front/cerequirement.export.php?format=csv \
  front/cerequirement.export.php?format=pdf "front/cerequirement.form.php?id=$(id ce_A)"
case $ROLE in
  none)
    expect "exigence CE de A, sans droit" 403 "$(code "$P/cerequirement.form.php?id=$(id ce_A)")"
    expect "etats CE sans droit" 403 \
      "$(code -d "save_statuses=1&statuses[$(id ce_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
    expect "perimetres CE sans droit" 403 \
      "$(code -d "update_ce_entities=1&ce_scope[$(id ce_entity_A)]=whole&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  reader)
    expect "etats CE en lecture" 403 \
      "$(code -d "save_statuses=1&statuses[$(id ce_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
    contains "registre CE : aucun enregistrement en lecture" 'name="save_statuses"' non "$(body "$P/cerequirement.php")"
    ;;
  limited|admin)
    expect "exigence CE, entite A" 200 "$(code "$P/cerequirement.form.php?id=$(id ce_A)")"
    expect "exigence CE, entite B" "$DENY" "$(code "$P/cerequirement.form.php?id=$(id ce_B)")"
    expect "modifier une exigence CE de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id ce_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
    expect "etats CE de B par le tableau : fiche ignoree si interdite" 302 \
      "$(code -d "save_statuses=1&statuses[$(id ce_B)]=in_progress&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
    # Registre de B demande sans y avoir acces : ignore, celui de A s'ouvre.
    contains "registre CE de B ouvert" "format=csv&amp;entities_id=$(id ce_entity_B)\"" "$SEE_B" \
      "$(body "$P/cerequirement.php?entities_id=$(id ce_entity_B)")"
    ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin (donc a tous les profils, dont le droit
# est plus faible), puis la selection du jeu de donnees est remise. Seul le super-admin peut la changer.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  ce_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  ce_frameworks() { # referentiels actifs
    local data key
    data="update_frameworks=1&_glpi_csrf_token=$(csrf)"
    for key in "$@"; do data="$data&frameworks%5B%5D=$key"; done
    code -d "$data" "$P/config.php"
  }
  contains "selection des referentiels lue : Cyber Essentials coche" cyber_essentials oui "$ce_selection"
  # shellcheck disable=SC2046 # cles sans espace, une par argument
  expect "desactiver Cyber Essentials" 302 "$(ce_frameworks $(grep -vx cyber_essentials <<< "$ce_selection"))"
  for ce_page in cerequirement.php "cerequirement.export.php?format=csv" "cerequirement.export.php?format=pdf" \
    "cerequirement.form.php?id=$(id ce_A)" "cerequirement.form.php?id=$(id ce_B)"; do
    expect "Cyber Essentials desactive : $ce_page refusee" 403 "$(code "$P/$ce_page")"
  done
  expect "Cyber Essentials desactive : etats refuses" 403 \
    "$(code -d "save_statuses=1&statuses[$(id ce_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
  expect "Cyber Essentials desactive : modification refusee" 403 \
    "$(code -d "update=1&id=$(id ce_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/cerequirement.form.php")"
  # shellcheck disable=SC2086
  expect "remettre la selection des referentiels" 302 "$(ce_frameworks $ce_selection)"
  expect "Cyber Essentials remis : registre ouvert" 200 "$(code "$P/cerequirement.php")"
fi
