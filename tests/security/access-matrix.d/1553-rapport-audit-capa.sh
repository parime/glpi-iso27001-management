# shellcheck shell=bash
# Issue #1553 : rapport PDF « Programme d'audit interne et CAPA ». Les non-conformites et les actions
# correctives n'y figurent qu'avec le droit de la rubrique « Non-conformites et amelioration » (test
# d'integration AuditProgrammeReportRightsTest). Ici : le rapport reste servi au profil « audits
# seuls » (iso-audits, sans ce droit), sans erreur de gabarit, et refuse sans le droit des audits.
# Jeu de donnees : setup.d/1481-droits-audits.php (compte iso-audits).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
capa_audit_only_login() { # ouvre la session d'iso-audits dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' \
      | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-audits" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  none)
    expect "front/audit.report.php : sans droit" 403 "$(code "$P/audit.report.php")"
    ;;
  reader)
    capa_saved_jar=$JAR
    JAR=$(mktemp)
    expect "rapport audit et CAPA : connexion du profil audits seuls" 0 "$(capa_audit_only_login; echo $?)"
    expect "front/audit.report.php : profil audits seuls, sans le droit des non-conformites" 200 \
      "$(code "$P/audit.report.php")"
    capa_type=$(curl -s -o /dev/null -w '%{content_type}' -c "$JAR" -b "$JAR" "$P/audit.report.php")
    contains "front/audit.report.php : profil audits seuls, PDF rendu" "application/pdf" oui "$capa_type"
    rm -f "$JAR"
    JAR=$capa_saved_jar
    ;;
  admin)
    expect "front/audit.report.php : super-admin" 200 "$(code "$P/audit.report.php")"
    ;;
esac
