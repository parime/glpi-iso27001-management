# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1873 : charge piegee dans un libelle, une valeur et un choix de parametre OSCAL, inseree dans
# le theme, l'intitule et le texte d'une exigence. Import confirme (le texte n'est affiche que sur la
# fiche du referentiel), page verifiee, puis referentiel purge.
oscal_prm_csrf() { curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'; }
oscal_prm=$(mktemp)
jq -n --arg c "$CANARY" '{catalog: {
  uuid: "7d9e1b34-5a6c-4f28-9b0d-3c4e5f6a7b8c",
  metadata: {title: "Parametres pieges fictifs", "last-modified": "2026-12-08T09:30:00Z", version: "1",
    "oscal-version": "1.2.3"},
  groups: [{id: "prm", title: "Theme {{ insert: param, p-value }}", controls: [{id: "prm-1",
    title: "Intitule {{ insert: param, p-label }}",
    params: [{id: "p-label", label: $c}, {id: "p-value", values: [$c]}, {id: "p-choice", select: {choice: [$c]}}],
    parts: [{name: "statement",
      prose: "Texte {{ insert: param, p-label }} {{ insert: param, p-value }} {{ insert: param, p-choice }}"}]}]}]}}' \
  > "$oscal_prm"
curl -s -o /dev/null -c "$JAR" -b "$JAR" -F analyse_custom_framework=1 -F "csv_file=@$oscal_prm;filename=catalog.json" \
  -F "_glpi_csrf_token=$(oscal_prm_csrf)" "$P/config.php"
rm -f "$oscal_prm"
check "front/config.php?tab=frameworks (apercu de parametres OSCAL pieges)" "$P/config.php?tab=frameworks"
oscal_prm_token=$(curl -s -c "$JAR" -b "$JAR" "$P/config.php?tab=frameworks" \
  | grep -o 'name="import_token" value="[^"]*"' | sed 's/.*value="//;s/"//' | head -n 1)
oscal_prm_url=$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" -d confirm_custom_framework=1 \
  -d "import_token=$oscal_prm_token" --data-urlencode "_glpi_csrf_token=$(oscal_prm_csrf)" "$P/config.php")
oscal_prm_id=${oscal_prm_url##*id=}
oscal_prm_page=$(curl -s -c "$JAR" -b "$JAR" "$P/customframework.form.php?id=$oscal_prm_id")
if [[ "$oscal_prm_id" =~ ^[0-9]+$ ]] && grep -q 'prm-1' <<< "$oscal_prm_page"; then
  check "front/customframework.form.php (parametres OSCAL pieges)" "$P/customframework.form.php?id=$oscal_prm_id"
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -d "purge=1&id=$oscal_prm_id" \
    --data-urlencode "_glpi_csrf_token=$(oscal_prm_csrf)" "$P/customframework.form.php"
else
  echo "::error::parametres OSCAL pieges : import non confirme (page non verifiee)"; FAIL=1
fi
