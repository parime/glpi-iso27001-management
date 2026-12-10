# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1432 : profil OSCAL piege en XML (titre et adresse de l'import), applique au referentiel
# piege du jeu XSS. L'apercu, dont la liste des imports du profil, doit tout restituer echappe.
# L'apercu est annule : rien n'est applique.
xml_csrf() { curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'; }
xml_escaped=$(sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g' -e 's/>/\&gt;/g' -e 's/"/\&quot;/g' <<< "$CANARY")
xml_profile=$(mktemp)
cat > "$xml_profile" <<XML
<?xml version="1.0" encoding="UTF-8"?>
<profile xmlns="http://csrc.nist.gov/ns/oscal/1.0" uuid="7a6b5c4d-3e2f-4a1b-9c8d-7e6f5a4b3c2d">
  <metadata>
    <title>$xml_escaped</title>
    <last-modified>2026-12-09T08:00:00Z</last-modified>
    <version>1</version>
    <oscal-version>1.2.3</oscal-version>
  </metadata>
  <import href="$xml_escaped">
    <include-all/>
  </import>
</profile>
XML
curl -s -o /dev/null -c "$JAR" -b "$JAR" -F analyse_oscal_profile=1 -F "framework=$(xid customframework)" \
  -F "profile_file[]=@$xml_profile;filename=profile.xml" -F "_glpi_csrf_token=$(xml_csrf)" "$P/config.php"
rm -f "$xml_profile"
xml_page=$(curl -s -c "$JAR" -b "$JAR" "$P/config.php?tab=frameworks")
if grep -q 'name="confirm_oscal_profile"' <<< "$xml_page"; then
  check "front/config.php?tab=frameworks (apercu d'un profil OSCAL XML piege)" "$P/config.php?tab=frameworks"
else
  echo "::error::profil OSCAL XML piege : pas d'apercu de l'application (page non verifiee)"; FAIL=1
fi
curl -s -o /dev/null -c "$JAR" -b "$JAR" -d cancel_oscal_profile=1 --data-urlencode "_glpi_csrf_token=$(xml_csrf)" \
  "$P/config.php"
