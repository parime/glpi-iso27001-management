# shellcheck shell=bash
# Issue #1446 : licences des composants des SBOM. Constats dans l'onglet « SBOM et VEX » (memes droits
# que l'onglet), derogation rattachee ou detachee (mise a jour du plugin et application visible),
# regles dans l'onglet Parc de la configuration (mise a jour de la configuration du plugin).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables), apres 869-sbom.sh.
case $ROLE in
  none|general) LIC_TAB=non; LIC_A=403; LIC_B=403 ;;
  reader)       LIC_TAB=oui; LIC_A=403; LIC_B=403 ;;
  limited)      LIC_TAB=oui; LIC_A=302; LIC_B=404 ;;
  *)            LIC_TAB=oui; LIC_A=302; LIC_B=302 ;;
esac
contains "onglet SBOM et VEX de A : constat de licence" "Composant licence securite A" $LIC_TAB \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id appliance_A)")"
# Derogation de B proposee a A : jamais rattachee si la personne ne la voit pas (message, retour).
expect "rattacher une derogation a un composant de A" $LIC_A \
  "$(code -d "link_license_waiver=1&appliances_id=$(id appliance_A)&component=Composant%20licence%20securite%20A&plugin_grcmanager_waivers_id=$(id waiver_B)&_glpi_csrf_token=$(csrf)" "$P/productsbom.form.php")"
if [ "$ROLE" != admin ]; then
  expect "detacher la derogation d'un composant de B" $LIC_B \
    "$(code -d "unlink_license_waiver=1&license_waivers_id=$(id sbomlicensewaiver_B)&_glpi_csrf_token=$(csrf)" "$P/productsbom.form.php")"
fi
case $ROLE in
  reader)
    contains "configuration, onglet Parc : regles de licence non modifiables" \
      'name="add_sbom_license_rules"' non "$(body "$P/config.php?tab=assets")"
    expect "front/config.php : regle de licence en lecture seule" 403 \
      "$(code -d "add_sbom_license_rules=1&sbom_license_ids=MIT&sbom_license_status=allowed&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  admin)
    contains "configuration, onglet Parc : regles de licence" 'id="grc-sbom-license-policy"' oui \
      "$(body "$P/config.php?tab=assets")"
    # Statut des licences sans regle laisse a sa valeur par defaut : rien ne change.
    expect "front/config.php : statut des licences sans regle" 302 \
      "$(code -d "save_sbom_license_default=1&sbom_license_status=review&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : regles de licence sans jeton CSRF" 403 \
      "$(code -d "save_sbom_license_default=1&sbom_license_status=review" "$P/config.php")" ;;
esac
