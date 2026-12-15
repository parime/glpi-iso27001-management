# shellcheck shell=bash
# Issue #1625 : un profil qui n'a, dans le plugin, que la ligne « Incidents de sécurité » (toutes ses
# cases, sans case « Lire » : comme les changements de GLPI) et l'accès à ISO 27001 voit l'entrée
# Assistance > Incidents de sécurité et ouvre la liste et l'incident de son entité. Aucune autre page
# du plugin ne lui est ouverte par ce droit (tableau de bord des risques refusé). Le profil sans droit
# reste refusé (liste et fiche).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1625-droits-incidents.php.
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

case $ROLE in
  reader)
    incidents_saved_jar=$JAR
    JAR=$(mktemp)
    expect "incidents seuls : connexion" 0 "$(section_only_login iso-incidents; echo $?)"
    incidents_menu=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    contains "incidents seuls : Assistance > Incidents de securite dans le menu" \
      '/plugins/grcmanager/front/securityincident.php"' oui "$incidents_menu"
    expect "incidents seuls : front/securityincident.php ouverte" 200 "$(code "$P/securityincident.php")"
    expect "incidents seuls : incident de A ouvert" 200 "$(code "$P/securityincident.form.php?id=$(id incident_A)")"
    expect "incidents seuls : registre des risques refuse" 403 "$(code "$P/risk.php")"
    rm -f "$JAR"
    JAR=$incidents_saved_jar
    ;;
  none)
    expect "sans droit : front/securityincident.php refusee" 403 "$(code "$P/securityincident.php")"
    expect "sans droit : incident de A refuse" 403 "$(code "$P/securityincident.form.php?id=$(id incident_A)")"
    ;;
esac
