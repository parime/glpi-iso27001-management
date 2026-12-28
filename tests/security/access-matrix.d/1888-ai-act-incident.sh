# shellcheck shell=bash
# Issue #1888 : incident grave de l'AI Act. La section de l'incident suit le droit de lire l'incident ; le
# nom d'un systeme d'IA d'une autre entite n'est jamais montre ; le reglage exige le droit de modifier le
# plugin. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
ai_incident=$(curl -s -c "$JAR" -b "$JAR" "$P/securityincident.form.php?id=$(id incident_A)")
contains "incident de A : choix AI Act" "ai_act_case" $SEE_INCIDENTS "$ai_incident"
contains "incident de A : systeme d'IA de B" "Systeme IA incident reserve B" $SEE_B "$ai_incident"
case $ROLE in none|reader)
  expect "front/config.php : incidents graves de l'AI Act sans le droit de modifier" 403 \
    "$(code -d "update_ai_act_incident=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
