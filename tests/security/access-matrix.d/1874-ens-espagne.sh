# shellcheck shell=bash
# Issue #1874 : registre ENS (Espagne), sous-page de Reglementations. Une mesure appartient au registre
# de son entite (lecture et modification par entite, fiche et tableau). A est de categorie BASICA, B de
# categorie ALTA : seul le registre de B contient op.cont.2.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ensrequirement.php front/ensrequirement.export.php?format=csv \
  front/ensrequirement.export.php?format=pdf "front/ensrequirement.form.php?id=$(id ens_A)"
case $ROLE in
  none)
    expect "mesure ENS de A, sans droit" 403 "$(code "$P/ensrequirement.form.php?id=$(id ens_A)")"
    expect "etats ENS sans droit" 403 \
      "$(code -d "save_measures=1&statuses[$(id ens_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/ensrequirement.form.php")"
    expect "niveaux ENS sans droit" 403 \
      "$(code -d "update_ens_entities=1&ens_level[$(id ens_entity_A)][C]=A&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  reader)
    expect "etats ENS en lecture" 403 \
      "$(code -d "save_measures=1&statuses[$(id ens_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/ensrequirement.form.php")"
    contains "registre ENS : aucun enregistrement en lecture" 'name="save_measures"' non "$(body "$P/ensrequirement.php")"
    ;;
  limited|admin)
    expect "mesure ENS, entite A" 200 "$(code "$P/ensrequirement.form.php?id=$(id ens_A)")"
    expect "mesure ENS, entite B" "$DENY" "$(code "$P/ensrequirement.form.php?id=$(id ens_B)")"
    expect "modifier une mesure ENS de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id ens_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/ensrequirement.form.php")"
    contains "export ENS : registre de B" "op.cont.2" "$SEE_B" \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/ensrequirement.export.php?format=csv&entities_id=$(id ens_entity_B)")"
    ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin (donc a tous les profils, dont le droit
# est plus faible), puis la selection du jeu de donnees est remise. Seul le super-admin peut la changer.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  ens_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  ens_frameworks() { # referentiels actifs
    local data key
    data="update_frameworks=1&_glpi_csrf_token=$(csrf)"
    for key in "$@"; do data="$data&frameworks%5B%5D=$key"; done
    code -d "$data" "$P/config.php"
  }
  contains "selection des referentiels lue : ENS coche" ens_es oui "$ens_selection"
  # shellcheck disable=SC2046 # cles sans espace, une par argument
  expect "desactiver ENS" 302 "$(ens_frameworks $(grep -vx ens_es <<< "$ens_selection"))"
  for ens_page in ensrequirement.php "ensrequirement.export.php?format=csv" "ensrequirement.export.php?format=pdf" \
    "ensrequirement.form.php?id=$(id ens_A)" "ensrequirement.form.php?id=$(id ens_B)"; do
    expect "ENS desactive : $ens_page refusee" 403 "$(code "$P/$ens_page")"
  done
  expect "ENS desactive : etats refuses" 403 \
    "$(code -d "save_measures=1&statuses[$(id ens_A)]=verified&_glpi_csrf_token=$(csrf)" "$P/ensrequirement.form.php")"
  expect "ENS desactive : modification refusee" 403 \
    "$(code -d "update=1&id=$(id ens_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/ensrequirement.form.php")"
  # shellcheck disable=SC2086
  expect "remettre la selection des referentiels" 302 "$(ens_frameworks $ens_selection)"
  expect "ENS remis : registre ouvert" 200 "$(code "$P/ensrequirement.php")"
fi
