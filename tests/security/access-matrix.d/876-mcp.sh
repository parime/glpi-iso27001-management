# shellcheck shell=bash
# Issue #876 : serveur MCP en lecture seule (front/mcp.php). Appels sans cookie, autorises par le seul
# jeton Bearer cree par setup.d/0876-mcp.php : le lecteur de A lit son risque, jamais celui de B ; le
# super-admin lit les deux ; sans jeton, jeton expire ou revoque : 401 ; GET : 405 ; Origin d'un autre
# site : 403 ; aucune ecriture. Le reglage du serveur (front/config.php) est refuse au lecteur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
MCP="$BASE/plugins/grcmanager/front/mcp.php"
mcp_call() { # jeton, corps JSON-RPC, [options curl...]
  local token=$1 json=$2
  shift 2
  curl -s -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
    ${token:+-H "Authorization: Bearer $token"} "$@" --data-binary "$json" "$MCP"
}
mcp_code() { mcp_call "$1" "$2" -o /dev/null -w '%{http_code}' "${@:3}"; }
mcp_tool() { # jeton, outil, arguments JSON
  mcp_call "$1" "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}"
}
MCP_LIST='{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
case $ROLE in
  none)
    expect "front/mcp.php : sans jeton" 401 "$(mcp_code '' "$MCP_LIST")"
    expect "front/mcp.php : jeton expire" 401 "$(mcp_code "$(id portal_token_mcp_expired)" "$MCP_LIST")"
    expect "front/mcp.php : jeton revoque" 401 "$(mcp_code "$(id portal_token_mcp_revoked)" "$MCP_LIST")"
    expect "front/mcp.php : jeton dans l'adresse refuse" 401 \
      "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data-binary "$MCP_LIST" \
        "$MCP?access_token=$(id portal_token_mcp_reader)")"
    expect "front/mcp.php : GET refuse" 405 \
      "$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $(id portal_token_mcp_reader)" "$MCP")"
    expect "front/mcp.php : Origin d'un autre site" 403 \
      "$(mcp_code "$(id portal_token_mcp_reader)" "$MCP_LIST" -H 'Origin: https://attacker.example')"
    contains "front/mcp.php : aucun cookie de session pose" "Set-Cookie" non \
      "$(mcp_call "$(id portal_token_mcp_reader)" "$MCP_LIST" -D - -o /dev/null)"
    ;;
  reader)
    token=$(id portal_token_mcp_reader)
    tools=$(mcp_call "$token" "$MCP_LIST")
    contains "front/mcp.php : outils de lecture du lecteur" "grc_list_risks" oui "$tools"
    contains "front/mcp.php : aucun outil d'ecriture" '"readOnlyHint":false' non "$tools"
    risks=$(mcp_tool "$token" grc_list_risks '{"search":"Risque securite"}')
    contains "front/mcp.php : risque de A liste" "\"id\":$(id risk)," oui "$risks"
    contains "front/mcp.php : risque de B absent de la liste" "Risque securite B" non "$risks"
    contains "front/mcp.php : fiche du risque de A" "Risque securite" oui \
      "$(mcp_tool "$token" grc_get_risk "{\"id\":$(id risk)}")"
    risk_b=$(mcp_tool "$token" grc_get_risk "{\"id\":$(id risk_B)}")
    contains "front/mcp.php : fiche du risque de B refusee" '"isError":true' oui "$risk_b"
    contains "front/mcp.php : fiche du risque de B sans contenu" "Risque securite B" non "$risk_b"
    contains "front/mcp.php : incident de B absent" "\"id\":$(id incident_B)," non \
      "$(mcp_tool "$token" grc_list_security_incidents '{}')"
    contains "front/mcp.php : methode d'ecriture inconnue" '"code":-32601' oui \
      "$(mcp_call "$token" '{"jsonrpc":"2.0","id":1,"method":"resources/write","params":{}}')"
    expect "front/config.php : activer le serveur MCP en lecture seule" 403 \
      "$(code -d "update_mcp_settings=1&mcp_enabled=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    code -d "revoke_mcp_token=1&mcp_token_id=$(id portal_token_mcp_admin_id)&_glpi_csrf_token=$(csrf)" "$P/config.php" >/dev/null
    expect "front/mcp.php : le lecteur ne revoque pas le jeton de l'administrateur" 200 \
      "$(mcp_code "$(id portal_token_mcp_admin)" "$MCP_LIST")"
    ;;
  admin)
    risk_b=$(mcp_tool "$(id portal_token_mcp_admin)" grc_get_risk "{\"id\":$(id risk_B)}")
    contains "front/mcp.php : le super-admin lit le risque de B" "Risque securite B" oui "$risk_b"
    ;;
esac
