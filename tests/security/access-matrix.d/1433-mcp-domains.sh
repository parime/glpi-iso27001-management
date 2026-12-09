# shellcheck shell=bash
# Issue #1433 : serveur MCP (front/mcp.php), outils et ressources des audits, des fournisseurs et de la
# continuite. Le lecteur de A lit l'audit, le constat, le risque fournisseur, le plan et le processus de
# A, jamais ceux de B (ni par un outil, ni par une ressource grcmanager://) ; le profil sans registres
# sensibles a les audits mais ni les fournisseurs ni la continuite ; le profil sans droit n'a aucun
# outil d'audit ; le super-admin lit B. Jetons crees par setup.d/1433-mcp-domains.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables), apres 876-mcp.sh.
MCP="$BASE/plugins/grcmanager/front/mcp.php"
mcp1433() { # jeton, corps JSON-RPC
  curl -s -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
    -H "Authorization: Bearer $1" --data-binary "$2" "$MCP"
}
mcp1433_tool() { # jeton, outil, arguments JSON
  mcp1433 "$1" "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"$2\",\"arguments\":$3}}"
}
mcp1433_read() { # jeton, URI
  mcp1433 "$1" "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"resources/read\",\"params\":{\"uri\":\"$2\"}}"
}
MCP1433_LIST='{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
case $ROLE in
  none)
    token=$(id portal_token_mcp_none)
    contains "front/mcp.php : sans droit, aucun outil d'audit" "grc_list_audits" non \
      "$(mcp1433 "$token" "$MCP1433_LIST")"
    contains "front/mcp.php : sans droit, outil d'audit refuse" '"code":-32602' oui \
      "$(mcp1433_tool "$token" grc_list_audits '{}')"
    contains "front/mcp.php : sans droit, aucune ressource d'audit" "grcmanager://audits" non \
      "$(mcp1433 "$token" '{"jsonrpc":"2.0","id":1,"method":"resources/list"}')"
    ;;
  general)
    tools=$(mcp1433 "$(id portal_token_mcp_general)" "$MCP1433_LIST")
    contains "front/mcp.php : sans registres sensibles, outils d'audit" "grc_list_audits" oui "$tools"
    contains "front/mcp.php : sans registres sensibles, aucun outil fournisseur" "grc_list_suppliers" non "$tools"
    contains "front/mcp.php : sans droit continuite, aucun outil de plan" "grc_list_continuity_plans" non "$tools"
    contains "front/mcp.php : sans registres sensibles, fournisseur refuse" '"code":-32602' oui \
      "$(mcp1433_tool "$(id portal_token_mcp_general)" grc_get_supplier "{\"id\":$(id supplier_tab)}")"
    ;;
  reader)
    token=$(id portal_token_mcp_reader)
    tools=$(mcp1433 "$token" "$MCP1433_LIST")
    for t in grc_audit_programme grc_list_audits grc_list_findings grc_list_suppliers grc_list_continuity_plans \
      grc_list_business_processes; do
      contains "front/mcp.php : outil $t du lecteur" "\"$t\"" oui "$tools"
    done
    contains "front/mcp.php : schemas de sortie declares" '"outputSchema"' oui "$tools"
    audits=$(mcp1433_tool "$token" grc_list_audits '{"search":"Audit securite","limit":50}')
    contains "front/mcp.php : audit de A liste" "\"id\":$(id audit)," oui "$audits"
    contains "front/mcp.php : audit de B absent de la liste" "Audit securite B" non "$audits"
    audit_b=$(mcp1433_tool "$token" grc_get_audit "{\"id\":$(id audit_B)}")
    contains "front/mcp.php : fiche de l'audit de B refusee" '"isError":true' oui "$audit_b"
    contains "front/mcp.php : fiche de l'audit de B sans contenu" "Audit securite B" non "$audit_b"
    contains "front/mcp.php : constat de A" "Constat securite A" oui \
      "$(mcp1433_tool "$token" grc_list_findings "{\"audit_id\":$(id audit)}")"
    contains "front/mcp.php : constat de B absent" "Constat securite B" non \
      "$(mcp1433_tool "$token" grc_list_findings "{\"audit_id\":$(id audit_B),\"limit\":50}")"
    supplier=$(mcp1433_tool "$token" grc_get_supplier "{\"id\":$(id supplier_tab)}")
    contains "front/mcp.php : risque fournisseur de A" "Risque onglet fournisseur A" oui "$supplier"
    contains "front/mcp.php : risque fournisseur de B absent" "Risque onglet fournisseur B" non "$supplier"
    plans=$(mcp1433_tool "$token" grc_list_continuity_plans '{"search":"Plan de reprise securite","limit":50}')
    contains "front/mcp.php : plan de A" "Plan de reprise securite A" oui "$plans"
    contains "front/mcp.php : plan de B absent" "Plan de reprise securite B" non "$plans"
    contains "front/mcp.php : fiche du plan de B refusee" '"isError":true' oui \
      "$(mcp1433_tool "$token" grc_get_continuity_plan "{\"id\":$(id continuityplan_B)}")"
    contains "front/mcp.php : processus de B absent" "Processus securite B" non \
      "$(mcp1433_tool "$token" grc_list_business_processes '{"search":"Processus securite","limit":50}')"
    contains "front/mcp.php : ressource de l'audit de A" "Audit securite" oui \
      "$(mcp1433_read "$token" "grcmanager://audits/$(id audit)")"
    audit_b=$(mcp1433_read "$token" "grcmanager://audits/$(id audit_B)")
    contains "front/mcp.php : ressource de l'audit de B introuvable" '"code":-32002' oui "$audit_b"
    contains "front/mcp.php : ressource de l'audit de B sans contenu" "Audit securite B" non "$audit_b"
    ;;
  admin)
    token=$(id portal_token_mcp_admin)
    contains "front/mcp.php : le super-admin lit l'audit de B" "Audit securite B" oui \
      "$(mcp1433_tool "$token" grc_get_audit "{\"id\":$(id audit_B)}")"
    contains "front/mcp.php : le super-admin lit le plan de B" "Plan de reprise securite B" oui \
      "$(mcp1433_read "$token" "grcmanager://continuity/plans/$(id continuityplan_B)")"
    ;;
esac
