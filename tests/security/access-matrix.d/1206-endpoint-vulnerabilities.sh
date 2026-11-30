# shellcheck shell=bash
# Issue #1206 : vulnerabilites SentinelOne suivies dans Parc > Securite du parc > Vulnerabilites du
# parc, et ticket de remediation par vulnerabilite. Refuse sans le droit de modifier le module, sans
# jeton CSRF ; une vulnerabilite d'un ordinateur d'une autre entite n'est ni affichee ni ticketee.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
endpoint_ticket() { # identifiant de la ligne : code HTTP et adresse de renvoi
  curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' \
    -d "create_endpoint_ticket=1&endpoint_vulnerability_id=$1&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php"
}
case $ROLE in
  none|reader)
    expect "front/parkvulnerability.php : ticket d'une vulnerabilite SentinelOne sans droit de modifier" 403 \
      "$(code -d "create_endpoint_ticket=1&endpoint_vulnerability_id=$(id endpoint_vuln_A)&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    ;;
  limited)
    contains "front/parkvulnerability.php : vulnerabilite d'un ordinateur de B absente" 'CVE-2026-12062' non \
      "$(body "$P/parkvulnerability.php")"
    contains "front/parkvulnerability.php : aucun ticket pour une vulnerabilite de B" 'ticket.form.php' non \
      "$(endpoint_ticket "$(id endpoint_vuln_B)")"
    ;;
  admin)
    page=$(body "$P/parkvulnerability.php")
    contains "front/parkvulnerability.php : cadre des vulnerabilites detectees sur les ordinateurs" \
      'id="grc-endpoint-vulnerabilities"' oui "$page"
    contains "front/parkvulnerability.php : vulnerabilite SentinelOne de A" 'CVE-2026-12061' oui "$page"
    contains "front/parkvulnerability.php : bouton de ticket" 'name="create_endpoint_ticket"' oui "$page"
    expect "front/parkvulnerability.php : ticket d'une vulnerabilite sans jeton CSRF" 403 \
      "$(code -d "create_endpoint_ticket=1&endpoint_vulnerability_id=$(id endpoint_vuln_A)" "$P/parkvulnerability.php")"
    ;;
esac
