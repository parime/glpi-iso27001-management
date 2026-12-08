# shellcheck shell=bash
# Issue #880 : catalogue MITRE ATLAS (active dans tests/security/setup.php). Vue du catalogue de
# risques et onglet du risque lisibles avec le droit du registre des risques, dans les entites de la
# session ; rattachement avec le droit de modifier le risque, jeton CSRF verifie par GLPI. Un profil
# en lecture seule n'ecrit rien. Fragment charge par tests/security/access-matrix.sh.
see_atlas=non; case $ROLE in reader|limited|admin) see_atlas=oui ;; esac
catalog=$(curl -s -c "$JAR" -b "$JAR" "$P/riskcatalog.php?view=atlas")
contains "front/riskcatalog.php?view=atlas : techniques MITRE ATLAS" "AML.T0051" $see_atlas "$catalog"
contains "front/riskcatalog.php?view=atlas : mention de licence Apache" "Apache License" $see_atlas "$catalog"
contains "onglet MITRE ATLAS du risque de A" "Atlas securite A" $see_atlas \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskAtlasTechnique$1' "$(id risk)")"
contains "onglet MITRE ATLAS du risque de B" "Atlas securite B" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskAtlasTechnique$1' "$(id risk_B)")"
expect "front/riskatlastechnique.form.php : ouvert sans envoi" 400 "$(code "$P/riskatlastechnique.form.php")"
expect "front/riskatlastechnique.form.php : rattachement sans jeton CSRF" 403 \
  "$(code -d "add=1&plugin_grcmanager_risks_id=$(id risk)&technique=AML.T0020" "$P/riskatlastechnique.form.php")"
expect "front/riskatlastechnique.form.php : technique sur le risque de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
  "$(code -d "add=1&plugin_grcmanager_risks_id=$(id risk_B)&technique=AML.T0020&_glpi_csrf_token=$(csrf)" "$P/riskatlastechnique.form.php")"
case $ROLE in
  reader)
    expect "front/riskatlastechnique.form.php : lecteur, rattachement refuse" 403 \
      "$(code -d "add=1&plugin_grcmanager_risks_id=$(id risk)&technique=AML.T0020&_glpi_csrf_token=$(csrf)" "$P/riskatlastechnique.form.php")"
    expect "front/riskatlastechnique.form.php : lecteur, retrait refuse" 403 \
      "$(code -d "purge=1&id=$(id atlas_A)&_glpi_csrf_token=$(csrf)" "$P/riskatlastechnique.form.php")"
    contains "lecteur : technique du risque de A toujours rattachee" "Atlas securite A" oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskAtlasTechnique$1' "$(id risk)")" ;;
  none|general)
    expect "front/riskcatalog.php?view=atlas : sans le droit des risques" 403 \
      "$(code "$P/riskcatalog.php?view=atlas")" ;;
esac
