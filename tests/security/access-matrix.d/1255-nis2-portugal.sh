# shellcheck shell=bash
# Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025), sous-page de Reglementations. Une exigence
# appartient au registre de son entite (front/dl125requirement.form.php : lecture et modification,
# par entite). Le registre de B est celui d'une entite publique pertinente du groupe A : seul lui
# contient les mesures du groupe A de l'annexe IV.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/dl125requirement.php front/dl125requirement.export.php?format=csv \
  front/dl125requirement.export.php?format=pdf
case $ROLE in
  none)
    expect "exigence NIS2 Portugal de A, sans droit" 403 "$(code "$P/dl125requirement.form.php?id=$(id dl125_A)")"
    ;;
  limited|admin)
    expect "exigence NIS2 Portugal, entite A" 200 "$(code "$P/dl125requirement.form.php?id=$(id dl125_A)")"
    expect "exigence NIS2 Portugal, entite B" "$DENY" "$(code "$P/dl125requirement.form.php?id=$(id dl125_B)")"
    expect "modifier une exigence NIS2 Portugal de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$(id dl125_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/dl125requirement.form.php")"
    dl125_csv=$(curl -s -c "$JAR" -b "$JAR" "$P/dl125requirement.export.php?format=csv&entities_id=$(id dl125_entity_B)")
    contains "export NIS2 Portugal : registre de B" "DL125-ART33-GA-TEC" "$SEE_B" "$dl125_csv"
    contains "export NIS2 Portugal : registre de A" "DL125-ART27-1A" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/dl125requirement.export.php?format=csv&entities_id=$(id dl125_entity_A)")"
    ;;
esac
