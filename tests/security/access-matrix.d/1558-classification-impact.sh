# shellcheck shell=bash
# Issue #1558 : classification des actifs dans l'analyse d'impact, sous le droit de la classification
# (droit commun du SMSI). « Application securite A » est classee (disponibilite haute, RTO, RPO).
# - profil « risques et applications » (iso-risques-app : rubrique Risques et applications, sans le
#   droit commun), joue pendant le passage du lecteur avec sa propre session : l'export pour le plan de
#   continuite (classification des actifs) ne cite pas l'application ;
# - super-admin : l'application figure dans l'export.
# Jeu de donnees : setup.d/1558-classification-impact.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
impact_export() {
  body "$P/impactanalysis.php?export=continuity"
}
impact_login() { # ouvre la session d'iso-risques-app dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' \
      | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-risques-app" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    impact_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil risques et applications : connexion" 0 "$(impact_login; echo $?)"
    expect "analyses de risques sans le droit commun : page ouverte" 200 "$(code "$P/impactanalysis.php")"
    contains "export du plan de continuite sans le droit de la classification" "Application securite A" non \
      "$(impact_export)"
    rm -f "$JAR"
    JAR=$impact_saved_jar
    ;;
  admin)
    contains "export du plan de continuite, super-admin : application classee" "Application securite A" oui \
      "$(impact_export)"
    ;;
esac
