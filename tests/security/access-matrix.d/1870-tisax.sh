# shellcheck shell=bash
# Issue #1870 : registre TISAX / VDA ISA, sous-page de Reglementations. Une question appartient au
# registre de son entite (lecture et modification par entite, fiche et tableau). Seul le registre de B
# contient les prototypes (8.1.1).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/tisaxrequirement.php front/tisaxrequirement.export.php?format=csv \
  front/tisaxrequirement.export.php?format=pdf
case $ROLE in
  none)
    expect "question TISAX de A, sans droit" 403 "$(code "$P/tisaxrequirement.form.php?id=$(id tisax_A)")"
    expect "reponses TISAX sans droit" 403 \
      "$(code -d "save_answers=1&answers[$(id tisax_A)]=3&_glpi_csrf_token=$(csrf)" "$P/tisaxrequirement.form.php")"
    expect "perimetre TISAX sans droit" 403 \
      "$(code -d "update_tisax_entities=1&tisax_level[$(id tisax_entity_A)]=al3&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  reader)
    expect "reponses TISAX en lecture" 403 \
      "$(code -d "save_answers=1&answers[$(id tisax_A)]=3&_glpi_csrf_token=$(csrf)" "$P/tisaxrequirement.form.php")"
    contains "registre TISAX : aucun enregistrement en lecture" 'name="save_answers"' non "$(body "$P/tisaxrequirement.php")"
    ;;
  limited|admin)
    expect "front/tisaxrequirement.form.php : question TISAX, entite A" 200 "$(code "$P/tisaxrequirement.form.php?id=$(id tisax_A)")"
    expect "question TISAX, entite B" "$DENY" "$(code "$P/tisaxrequirement.form.php?id=$(id tisax_B)")"
    expect "modifier une question TISAX de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id tisax_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/tisaxrequirement.form.php")"
    contains "export TISAX : registre de B" "8.1.1;" "$SEE_B" \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/tisaxrequirement.export.php?format=csv&entities_id=$(id tisax_entity_B)")"
    ;;
esac
