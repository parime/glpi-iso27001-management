# shellcheck shell=bash
# Issue #1511 : droit dedie au signalement de risques en libre-service (lecture : ouvrir la page ;
# creation : envoyer). Les profils de la matrice l'ont recu comme a la migration (872-reported-risks.sh
# inchange) ; ici, deux comptes de plus, chacun avec sa propre session (autre fichier de cookies) :
# - iso-sans-signalement (droit retire, aucun autre droit du plugin) : page, onglet des preferences et
#   envoi refuses ;
# - iso-simplifie (interface simplifiee, seul le droit de signalement) : GLPI garde le droit dans sa
#   session, la page s'ouvre et l'envoi est accepte (titre vide : refuse avec un message, rien de cree).
# Joue pendant le passage du gestionnaire limite (avant le comptage des profils en lecture seule).
# Jeu de donnees : setup.d/1511-droit-signalement.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
report_login() { # identifiant, page de front/ ouverte a ce compte : ouvre la session dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=$1" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/$2")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

helpdesk_csrf() { # jeton CSRF lu sur une page ouverte a l'interface simplifiee (csrf() lit central.php)
  curl -s -c "$JAR" -b "$JAR" "$BASE/front/preference.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'
}

case $ROLE in
  limited)
    report_saved_jar=$JAR

    JAR=$(mktemp)
    expect "sans droit de signalement : connexion" 0 "$(report_login iso-sans-signalement central.php; echo $?)"
    expect "sans droit de signalement : front/reportedrisk.mine.php refusee" 403 "$(code "$P/reportedrisk.mine.php")"
    expect "sans droit de signalement : envoi avec jeton refuse" 403 \
      "$(code -d "report=1&name=Signalement%20refuse&description=y&_glpi_csrf_token=$(csrf)" "$P/reportedrisk.mine.php")"
    contains "sans droit de signalement : onglet des preferences vide" 'grc-reportedrisk-form' non \
      "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CReportedRisk$1' 2)"
    rm -f "$JAR"

    JAR=$(mktemp)
    expect "interface simplifiee avec le droit : connexion" 0 "$(report_login iso-simplifie preference.php; echo $?)"
    expect "interface simplifiee avec le droit : front/reportedrisk.mine.php ouverte" 200 "$(code "$P/reportedrisk.mine.php")"
    contains "interface simplifiee avec le droit : formulaire d'envoi" 'grc-reportedrisk-form' oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/reportedrisk.mine.php")"
    expect "interface simplifiee avec le droit : envoi incomplet avec jeton" 302 \
      "$(code -d "report=1&name=&description=y&_glpi_csrf_token=$(helpdesk_csrf)" "$P/reportedrisk.mine.php")"
    rm -f "$JAR"

    JAR=$report_saved_jar
    ;;
esac
