# shellcheck shell=bash
# Issue #1410 : vulnerabilites Defender for Endpoint suivies dans Parc > Securite du parc >
# Vulnerabilites du parc, origine affichee ; celle d'un ordinateur d'une autre entite n'est pas
# affichee ; reglage du versement dans le bloc Microsoft Entra ID (onglet Connecteurs), refuse en
# lecture seule. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader)
    expect "front/config.php : versement des vulnerabilites Defender en lecture seule" 403 \
      "$(code -d "save_mfa_graph=1&endpoint_settings=1&endpoint_defender_enabled=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  limited)
    contains "front/parkvulnerability.php : vulnerabilite Defender d'un ordinateur de B absente" 'CVE-2026-14102' non \
      "$(body "$P/parkvulnerability.php")"
    ;;
  admin)
    page=$(body "$P/parkvulnerability.php")
    contains "front/parkvulnerability.php : vulnerabilite Defender de A" 'CVE-2026-14101' oui "$page"
    contains "front/parkvulnerability.php : origine Defender for Endpoint affichee" 'Defender for Endpoint' oui "$page"
    contains "front/config.php?tab=connectors : reglage du versement Defender" \
      'name="endpoint_defender_park_vulnerabilities"' oui "$(body "$P/config.php?tab=connectors")"
    ;;
esac
