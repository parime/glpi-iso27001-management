# shellcheck shell=bash
# Issue #1872 : registre BSI C5, sous-page de Reglementations. Un critere appartient au registre de son
# entite (lecture et modification par entite, fiche et tableau). A est cliente, B prestataire : seul le
# registre de B contient les sous-criteres AM-07.01B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/c5requirement.php front/c5requirement.export.php?format=csv \
  front/c5requirement.export.php?format=pdf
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
    contains "export C5 : registre de B" "AM-07.01B" "$SEE_B" \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/c5requirement.export.php?format=csv&entities_id=$(id c5_entity_B)")"
    ;;
esac
