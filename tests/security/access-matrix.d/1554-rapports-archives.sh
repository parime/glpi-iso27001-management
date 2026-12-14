# shellcheck shell=bash
# Issue #1554 : rapports PDF archives lus avec les droits de leur contenu
# (setup.d/1554-rapports-archives.php).
# - iso-smsi-sans-amelioration (droit commun et Documents, sans le droit des non-conformites) : le
#   stock d'ecarts archive lui est refuse ;
# - iso-amelioration-sans-risques (droit des non-conformites et Documents, sans risques ni audits) :
#   il ouvre la revue de direction, pas son dossier archive qui contient risques et audits ;
# - super-admin : les deux documents s'ouvrent.
# Joue pendant le passage du lecteur, avec des sessions propres (autre fichier de cookies).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
archived_login() { # ouvre la session du compte $1 dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=$1" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    archived_saved_jar=$JAR
    JAR=$(mktemp)
    expect "rapports archives : connexion sans le droit des non-conformites" 0 \
      "$(archived_login iso-smsi-sans-amelioration; echo $?)"
    expect "stock d'ecarts archive sans le droit des non-conformites" 403 \
      "$(code "$BASE/front/document.send.php?docid=$(id archived_gapstock)")"

    expect "rapports archives : connexion sans le droit des risques" 0 \
      "$(archived_login iso-amelioration-sans-risques; echo $?)"
    expect "revue de direction sans le droit des risques" 200 \
      "$(code "$P/managementreview.form.php?id=$(id mreview)")"
    expect "dossier de revue archive sans le droit des risques ni des audits" 403 \
      "$(code "$BASE/front/document.send.php?docid=$(id archived_dossier)")"
    rm -f "$JAR"
    JAR=$archived_saved_jar
    ;;
  admin)
    expect "stock d'ecarts archive, super-admin" 200 \
      "$(code "$BASE/front/document.send.php?docid=$(id archived_gapstock)")"
    expect "dossier de revue archive, super-admin" 200 \
      "$(code "$BASE/front/document.send.php?docid=$(id archived_dossier)")"
    ;;
esac
