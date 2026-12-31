# shellcheck shell=bash
# Issue #2017 : dossiers surveilles des rapports de tests d'intrusion : journal de l'entite A seulement,
# chemin du serveur reserve a la personne qui regle GLPI, reglage et suppression refuses sans droit.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
P=${P:-$BASE/plugins/grcmanager/front}
scan_folder_post() { # champs, avec le jeton CSRF
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
if [ "$ROLE" = reader ]; then
  SCAN_PAGE="$(body "$P/scannerimport.php")"
  contains "dossiers surveilles : journal de A" "rapport-surveille-A.xml" oui "$SCAN_PAGE"
  contains "dossiers surveilles : journal de B (autre entite)" "rapport-surveille-B.xml" non "$SCAN_PAGE"
  contains "dossiers surveilles : reglage de B (autre entite)" "Dossier surveille securite B" non "$SCAN_PAGE"
  contains "dossiers surveilles : chemin du serveur absent du journal" "/srv/grc-securite" non "$SCAN_PAGE"
  SCAN_SETTINGS="$(body "$P/config.php?tab=assets")"
  contains "dossiers surveilles : reglage de A en lecture" "Dossier surveille securite A" oui "$SCAN_SETTINGS"
  contains "dossiers surveilles : chemin du serveur absent en lecture" "/srv/grc-securite" non "$SCAN_SETTINGS"
  contains "dossiers surveilles : aucun formulaire en lecture" 'name="save_scan_folder"' non "$SCAN_SETTINGS"
fi
case $ROLE in
  none|reader|limited|general)
    for scan_id in 0 "$(id scanfolder_A)" "$(id scanfolder_B)"; do
      expect "front/config.php : regler le dossier surveille $scan_id sans droit" 403 \
        "$(scan_folder_post "save_scan_folder=1&scan_folder=$scan_id&scan_name=Refuse&scan_folder_path=/srv&scan_entities_id=0")"
      expect "front/config.php : supprimer le dossier surveille $scan_id sans droit" 403 \
        "$(scan_folder_post "delete_scan_folder=1&scan_folder=$scan_id")"
    done ;;
  admin)
    expect "front/config.php : supprimer un dossier surveille inconnu" 403 \
      "$(scan_folder_post "delete_scan_folder=1&scan_folder=999999999")" ;;
esac
expect "front/config.php : dossier surveille sans jeton CSRF" 403 \
  "$(code -d "delete_scan_folder=1&scan_folder=$(id scanfolder_A)" "$P/config.php")"
