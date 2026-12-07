# shellcheck shell=bash
# Issue #917 : connecteurs MFA Okta et Google Workspace et lecture planifiee (onglet Connecteurs),
# lecture sur clic depuis la page Couverture MFA. Un profil en lecture seule voit les blocs sans
# pouvoir enregistrer, tester ni lire ; aucun secret n'est reaffiche.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader)
    page=$(body "$P/config.php?tab=connectors")
    for id in grc-okta-mfa-config grc-google-mfa-config; do
      contains "configuration, Connecteurs : bloc $id affiche en lecture" "id=\"$id\"" oui "$page"
    done
    for b in save_mfa_okta save_mfa_google; do
      contains "configuration, Connecteurs : aucun bouton $b en lecture" "name=\"$b\"" non "$page"
    done
    for b in save_mfa_okta test_mfa_okta save_mfa_google test_mfa_google; do
      expect "front/config.php : $b en lecture seule" 403 \
        "$(code -d "$b=1&mfa_auto_okta=1&mfa_auto_google=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    done
    expect "front/config.php : lecture planifiee Graph en lecture seule" 403 \
      "$(code -d "save_mfa_graph=1&mfa_auto_entra=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    for p in okta google; do
      expect "front/mfacoverage.php : lecture $p en lecture seule" 403 \
        "$(code -d "fetch_mfa_provider=1&provider=$p&_glpi_csrf_token=$(csrf)" "$P/mfacoverage.php")"
    done
    contains "front/mfacoverage.php : cadre de lecture directe" 'id="grc-mfa-direct"' oui "$(body "$P/mfacoverage.php")"
    contains "front/mfacoverage.php : aucun bouton de lecture en lecture seule" 'name="fetch_mfa_provider"' non \
      "$(body "$P/mfacoverage.php")" ;;
  limited|admin)
    page=$(body "$P/config.php?tab=connectors")
    contains "configuration, Connecteurs : Okta modifiable" 'name="save_mfa_okta"' oui "$page"
    contains "configuration, Connecteurs : Google Workspace modifiable" 'name="save_mfa_google"' oui "$page"
    contains "configuration, Connecteurs : jeton Okta jamais reaffiche" 'name="mfa_okta_token" value=""' oui "$page"
    contains "configuration, Connecteurs : lecture planifiee proposee" 'name="mfa_auto_okta"' oui "$page"
    expect "front/config.php : Okta sans jeton CSRF" 403 \
      "$(code -d "save_mfa_okta=1&mfa_okta_domain=" "$P/config.php")"
    expect "front/config.php : Google Workspace sans jeton CSRF" 403 \
      "$(code -d "save_mfa_google=1&mfa_google_admin=" "$P/config.php")"
    expect "front/mfacoverage.php : lecture directe sans jeton CSRF" 403 \
      "$(code -d "fetch_mfa_provider=1&provider=okta" "$P/mfacoverage.php")" ;;
esac
