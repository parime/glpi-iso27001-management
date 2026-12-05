# shellcheck shell=bash
# Issue #1266, etape 3 : "Verifier une CVE" dans Parc > Securite du parc > Vulnerabilites du parc,
# et ticket d'une CVE pour un logiciel du parc. Le ticket est refuse sans le droit de modifier le
# module et sans jeton CSRF ; la verification elle-meme demande seulement la lecture de la page.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none|reader)
    expect "front/parkvulnerability.php : ticket d'une CVE sans droit de modifier" 403 \
      "$(code -d "create_cve_ticket=1&canonical_id=1&cve_id=CVE-2026-12661&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    ;;
  admin)
    page=$(body "$P/parkvulnerability.php")
    contains "front/parkvulnerability.php : carte Verifier une CVE" 'id="grc-cve-check"' oui "$page"
    expect "front/parkvulnerability.php : ticket d'une CVE sans jeton CSRF" 403 \
      "$(code -d "create_cve_ticket=1&canonical_id=1&cve_id=CVE-2026-12661" "$P/parkvulnerability.php")"
    expect "front/parkvulnerability.php : verification d'une CVE sans jeton CSRF" 403 \
      "$(code -d "check_cve=1&check_cves=CVE-2026-12661" "$P/parkvulnerability.php")"
    ;;
esac
