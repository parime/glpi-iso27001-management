# shellcheck shell=bash
# Issue #839 : conformite des postes (Intune, Defender for Endpoint), appareils de l'entite A seulement ;
# lecture et effacement refuses en lecture seule ; reglages dans l'onglet Connecteurs (bloc Graph).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/endpointcompliance.php
if [ "$ROLE" = reader ]; then
  contains "conformite des postes : appareil de A" "Poste conformite securite A" oui "$(body "$P/endpointcompliance.php")"
  contains "conformite des postes : rien de B" "Poste conformite securite B" non "$(body "$P/endpointcompliance.php")"
  expect "front/endpointcompliance.php : lecture en lecture seule" 403 \
    "$(code -d "read_endpoints=1&_glpi_csrf_token=$(csrf)" "$P/endpointcompliance.php")"
  expect "front/endpointcompliance.php : effacement en lecture seule" 403 \
    "$(code -d "clear_endpoints=1&_glpi_csrf_token=$(csrf)" "$P/endpointcompliance.php")"
  expect "front/config.php : lecture Intune en lecture seule" 403 \
    "$(code -d "save_mfa_graph=1&endpoint_settings=1&endpoint_intune_enabled=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
