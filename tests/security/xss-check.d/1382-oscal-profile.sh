# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1382 : profil OSCAL piege (titre, version) applique au referentiel piege du jeu XSS (code et
# intitule des exigences). L'apercu, dans l'onglet Referentiels de la configuration, doit tout
# restituer echappe. L'apercu est annule : rien n'est applique.
profile_csrf() { curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'; }
profile_xss=$(mktemp)
jq -n --arg c "$CANARY" '{profile: {
  uuid: "5e4d3c2b-1a09-4f8e-8d7c-6b5a49382716",
  metadata: {title: $c, "last-modified": "2026-12-08T09:30:00Z", version: $c, "oscal-version": "1.2.3"},
  imports: [{href: "#0f6c3f1e-6d2a-4b8e-9c1d-2a3b4c5d6e7f", "include-all": {}}]}}' > "$profile_xss"
curl -s -o /dev/null -c "$JAR" -b "$JAR" -F analyse_oscal_profile=1 -F "framework=$(xid customframework)" \
  -F "profile_file=@$profile_xss;filename=profile.json" -F "_glpi_csrf_token=$(profile_csrf)" "$P/config.php"
rm -f "$profile_xss"
profile_page=$(curl -s -c "$JAR" -b "$JAR" "$P/config.php?tab=frameworks")
if grep -q 'name="confirm_oscal_profile"' <<< "$profile_page"; then
  check "front/config.php?tab=frameworks (apercu d'un profil OSCAL piege)" "$P/config.php?tab=frameworks"
else
  echo "::error::profil OSCAL piege : pas d'apercu de l'application (page non verifiee)"; FAIL=1
fi
curl -s -o /dev/null -c "$JAR" -b "$JAR" -d cancel_oscal_profile=1 --data-urlencode "_glpi_csrf_token=$(profile_csrf)" \
  "$P/config.php"
