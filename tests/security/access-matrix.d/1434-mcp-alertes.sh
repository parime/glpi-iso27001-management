# shellcheck shell=bash
# Issue #876 : serveur MCP (front/mcp.php), fiches creees depuis une alerte interne : lisibles a l'ecran
# (front/risk.form.php), jamais transmises a l'assistant, meme au super-admin. Noms de personnes
# masques par defaut ; reglage du serveur (front/config.php) refuse sans la configuration de GLPI.
# Donnees : setup.d/1434-mcp-alertes.php ; jetons : setup.d/0876-mcp.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
mcp1434_tool() { # jeton, outil, arguments JSON
  curl -s -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
    -H "Authorization: Bearer $1" \
    --data-binary "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}" \
    "$BASE/plugins/grcmanager/front/mcp.php"
}
case $ROLE in
  reader|admin)
    token=$(id "portal_token_mcp_$ROLE")
    expect "front/risk.form.php : risque issu d'une alerte lisible a l'ecran" 200 \
      "$(code "$P/risk.form.php?id=$(id mcp_alert_risk)")"
    contains "front/mcp.php : risque issu d'une alerte absent de la liste" "Alerte MCP risque" non \
      "$(mcp1434_tool "$token" grc_list_risks '{"search":"MCP risque securite"}')"
    alert_risk=$(mcp1434_tool "$token" grc_get_risk "{\"id\":$(id mcp_alert_risk)}")
    contains "front/mcp.php : risque issu d'une alerte refuse" '"isError":true' oui "$alert_risk"
    contains "front/mcp.php : risque issu d'une alerte sans contenu" "Alerte MCP" non "$alert_risk"
    expect "front/nonconformity.form.php : ecart issu d'une alerte lisible a l'ecran" 200 \
      "$(code "$P/nonconformity.form.php?id=$(id mcp_alert_nc)")"
    contains "front/mcp.php : ecart issu d'une alerte absent des constats" "Alerte MCP ecart" non \
      "$(mcp1434_tool "$token" grc_list_findings '{"open":true,"limit":50}')"
    owned=$(mcp1434_tool "$token" grc_get_risk "{\"id\":$(id mcp_owned_risk)}")
    contains "front/mcp.php : risque ordinaire transmis" "Proprietaire MCP risque securite" oui "$owned"
    contains "front/mcp.php : nom du proprietaire masque" '"owner":"[name hidden]"' oui "$owned"
    contains "front/mcp.php : identifiant du proprietaire absent" "iso-gestionnaire" non "$owned"
    ;;
esac
if [ "$ROLE" = admin ]; then
  contains "front/mcp.php : incident issu d'une alerte absent de la liste" "Alerte MCP incident" non \
    "$(mcp1434_tool "$token" grc_list_security_incidents '{"search":"Alerte MCP"}')"
  contains "front/mcp.php : incident issu d'une alerte refuse" '"isError":true' oui \
    "$(mcp1434_tool "$token" grc_get_security_incident "{\"id\":$(id mcp_alert_incident)}")"
else
  expect "front/config.php : donner les noms a l'assistant sans la configuration de GLPI" 403 \
    "$(code -d "update_mcp_settings=1&mcp_enabled=1&mcp_person_names=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
