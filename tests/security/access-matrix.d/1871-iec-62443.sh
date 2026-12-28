# shellcheck shell=bash
# Issue #1871 : registre IEC 62443, sous-page de Reglementations. Une exigence appartient au registre de
# son entite (lecture et modification par entite, fiche et tableau). Seul le registre de B contient le
# programme de l'exploitant (AVAIL 2.5).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
iec_form="$P/iec62443requirement.form.php"
iec_a=$(id iec62443_A)
iec_b=$(id iec62443_B)
readable front/iec62443requirement.php front/iec62443requirement.export.php?format=csv \
  front/iec62443requirement.export.php?format=pdf "front/iec62443requirement.form.php?id=$iec_a"
case $ROLE in
  none|reader)
    expect "etats IEC 62443 sans droit de modifier" 403 \
      "$(code -d "save_statuses=1&statuses[$iec_a]=verified&_glpi_csrf_token=$(csrf)" "$iec_form")"
    expect "exigence IEC 62443 sans droit de modifier" 403 \
      "$(code -d "update=1&id=$iec_a&comment=securite&_glpi_csrf_token=$(csrf)" "$iec_form")"
    ;;
  limited|admin)
    expect "front/iec62443requirement.form.php : exigence, entite A" 200 "$(code "$iec_form?id=$iec_a")"
    expect "exigence IEC 62443, entite B" "$DENY" "$(code "$iec_form?id=$iec_b")"
    expect "modifier une exigence IEC 62443 de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(code -d "update=1&id=$iec_b&comment=securite&_glpi_csrf_token=$(csrf)" "$iec_form")"
    contains "export IEC 62443 : registre de B" "AVAIL 2.5" "$SEE_B" \
      "$(body "$P/iec62443requirement.export.php?format=csv&entities_id=$(id iec62443_entity_B)")"
    ;;
esac
if [ "$ROLE" = none ]; then
  expect "exigence IEC 62443 de A, sans droit" 403 "$(code "$iec_form?id=$iec_a")"
  expect "reglage IEC 62443 sans droit" 403 \
    "$(code -d "update_iec62443_entities=1&iec62443_target[$(id iec62443_entity_A)]=4&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
