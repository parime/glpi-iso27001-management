# shellcheck shell=bash
# Issue #1450 : reglages du plugin en fichier YAML (front/settingsfile.php), cadre de l'onglet General.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# Sans droit de modifier la configuration du plugin : page refusee, cadre absent, aucun export.
case $ROLE in
  none|reader)
    expect "front/settingsfile.php : refuse sans droit de modifier la configuration" 403 "$(code "$P/settingsfile.php")"
    expect "front/settingsfile.php : export refuse sans droit" 403 "$(code -d "export_settings_file=1&_glpi_csrf_token=$(csrf)" "$P/settingsfile.php")"
    contains "configuration, onglet General : pas de cadre des reglages en fichier" 'id="grc-settings-file"' non \
      "$(body "$P/config.php?tab=general")" ;;
  admin)
    expect "front/settingsfile.php : ouvert au super-admin" 200 "$(code "$P/settingsfile.php")"
    contains "configuration, onglet General : cadre des reglages en fichier" 'id="grc-settings-file"' oui \
      "$(body "$P/config.php?tab=general")"
    contains "configuration, onglet General : bouton d'export" 'name="export_settings_file"' oui \
      "$(body "$P/config.php?tab=general")"
    # Envoi de formulaire ordinaire (sans l'en-tete X-Requested-With de body(), avec lequel GLPI
    # attend le jeton CSRF dans un en-tete) : la reponse est le fichier telecharge.
    export=$(curl -s -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "export_settings_file=1&_glpi_csrf_token=$(csrf)" "$P/settingsfile.php")
    contains "export des reglages : fichier au format du plugin" 'format: grcmanager-settings' oui "$export"
    contains "export des reglages : aucune valeur d'etat technique" '_last_run:' non "$export" ;;
esac
