# shellcheck shell=bash
# Issue #1874 : registre ENS (Espagne), sous-page de Reglementations. Une mesure appartient au registre
# de son entite (lecture et modification par entite, fiche et tableau). A est de categorie BASICA, B de
# categorie ALTA : seul le registre de B contient op.cont.2.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ensrequirement.php front/ensrequirement.export.php?format=csv \
  front/ensrequirement.export.php?format=pdf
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
