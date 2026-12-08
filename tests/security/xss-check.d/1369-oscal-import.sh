# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1369 : catalogue OSCAL piege (nom du catalogue, theme, intitule, texte, libelle de la mesure).
# L'apercu de l'import, dans l'onglet Referentiels de la configuration, doit tout restituer echappe.
oscal_csrf() { curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'; }
oscal_xss=$(mktemp)
jq -n --arg c "$CANARY" '{catalog: {
  uuid: "0f6c3f1e-6d2a-4b8e-9c1d-2a3b4c5d6e7f",
  metadata: {title: $c, "last-modified": "2026-12-08T09:30:00Z", version: $c, "oscal-version": "1.2.3"},
  groups: [{id: "xss", title: $c, controls: [{id: "xss-1", title: $c,
    props: [{name: "label", value: ("X-" + $c)}],
    parts: [{id: "xss-1_smt", name: "statement", prose: $c}]}]}]}}' > "$oscal_xss"
curl -s -o /dev/null -c "$JAR" -b "$JAR" -F analyse_custom_framework=1 -F "csv_file=@$oscal_xss;filename=catalog.json" \
  -F "_glpi_csrf_token=$(oscal_csrf)" "$P/config.php"
rm -f "$oscal_xss"
oscal_page=$(curl -s -c "$JAR" -b "$JAR" "$P/config.php?tab=frameworks")
if grep -q 'name="confirm_custom_framework"' <<< "$oscal_page"; then
  check "front/config.php?tab=frameworks (apercu d'un catalogue OSCAL piege)" "$P/config.php?tab=frameworks"
else
  echo "::error::catalogue OSCAL piege : pas d'apercu de l'import (page non verifiee)"; FAIL=1
fi
curl -s -o /dev/null -c "$JAR" -b "$JAR" -d cancel_custom_framework=1 --data-urlencode "_glpi_csrf_token=$(oscal_csrf)" \
  "$P/config.php"
