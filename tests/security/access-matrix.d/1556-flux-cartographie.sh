# shellcheck shell=bash
# Issue #1556 : calque des flux de la cartographie sous le droit de la matrice des flux (registre
# sensible). Flux de la matrice de A, du PC de A vers « PC garantie securite A », ports 15560
# (setup.d/1556-flux-cartographie.php).
# - profil « risques et parc » (iso-risques-parc : rubrique Risques et ordinateurs, sans le droit des
#   registres sensibles), joue pendant le passage du lecteur avec sa propre session : ni les ports du
#   flux ni le PC atteint par le flux dans la carte du PC de A ;
# - lecteur et super-admin (droit des registres sensibles) : le flux et ses ports sont listes.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
flow_map() { # carte du PC de A, calque des flux demande
  body "$P/cartography.php?itemtype=Computer&items_id=$(id computer_A)&direction=down&flows=1"
}
flow_login() { # ouvre la session d'iso-risques-parc dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' \
      | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-risques-parc" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    flows_reader=$(flow_map)
    contains "calque des flux, lecteur : ports du flux de A" "15560" oui "$flows_reader"
    contains "calque des flux, lecteur : PC atteint par le flux" "PC garantie securite A" oui "$flows_reader"

    flow_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil risques et parc : connexion" 0 "$(flow_login; echo $?)"
    flows_risk=$(flow_map)
    contains "calque des flux sans le droit de la matrice : carte du PC de A" "PC securite A<" oui "$flows_risk"
    contains "calque des flux sans le droit de la matrice : ports caches" "15560" non "$flows_risk"
    contains "calque des flux sans le droit de la matrice : PC du flux absent" "PC garantie securite A" non \
      "$flows_risk"
    contains "onglet Cartographie sans le droit de la matrice : ports caches" "15560" non \
      "$(tab Computer 'GlpiPlugin%5CGrcmanager%5CCartography$1' "$(id computer_A)")"
    rm -f "$JAR"
    JAR=$flow_saved_jar
    ;;
  admin)
    contains "calque des flux, super-admin : ports du flux de A" "15560" oui "$(flow_map)"
    ;;
esac
