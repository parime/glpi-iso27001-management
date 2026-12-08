# shellcheck shell=bash
# Issue #1372 : donnees metier citees par une valeur metier EBIOS RM (atelier 1) et par un traitement
# du registre RGPD. Lier une donnee a une valeur metier exige de modifier l'etude et de lire la
# donnee ; lier une donnee a un traitement exige de modifier la donnee et de lire le traitement.
# Une etude, un traitement ou une donnee d'une autre entite n'est jamais nomme.
# Pages : front/businessdataebiosvalue.form.php, front/processingactivity.form.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
bdl_ebios() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/businessdataebiosvalue.form.php"
}
bdl_gdpr() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/processingactivity.form.php"
}
bdl_tab() { # onglet, id de la donnee
  tab GlpiPlugin%5CGrcmanager%5CBusinessData "GlpiPlugin%5CGrcmanager%5C$1" "$2"
}
BDL_DATA=GlpiPlugin%5CGrcmanager%5CBusinessData
case $ROLE in
  none|general)
    expect "front/businessdataebiosvalue.form.php : lier sans droit" 403 \
      "$(bdl_ebios "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&plugin_grcmanager_ebiosvalues_id=$(id bd_value_A)")"
    expect "front/processingactivity.form.php : relier la donnee sans droit RGPD" 403 \
      "$(bdl_gdpr "link_item=1&plugin_grcmanager_processingactivities_id=$(id processing_A)&itemtype=$BDL_DATA&items_id=$(id businessdata_A)")"
    contains "onglet EBIOS RM de la donnee de A : rien" "Etude donnees metier securite A" non \
      "$(bdl_tab 'BusinessDataEbiosValue$1' "$(id businessdata_A)")"
    contains "atelier 1 de l'etude de A : aucune donnee nommee" "Donnee metier securite A" non \
      "$(tab GlpiPlugin%5CGrcmanager%5CEbiosStudy 'GlpiPlugin%5CGrcmanager%5CEbiosStudy$1' "$(id bd_study_A)")"
    ;;
  reader|limited)
    contains "onglet EBIOS RM de la donnee de A" "Etude donnees metier securite A" oui \
      "$(bdl_tab 'BusinessDataEbiosValue$1' "$(id businessdata_A)")"
    contains "onglet EBIOS RM de la donnee de B : rien" "Etude donnees metier securite B" non \
      "$(bdl_tab 'BusinessDataEbiosValue$1' "$(id businessdata_B)")"
    contains "atelier 1 de l'etude de A : donnee de A" "Donnee metier securite A" oui \
      "$(tab GlpiPlugin%5CGrcmanager%5CEbiosStudy 'GlpiPlugin%5CGrcmanager%5CEbiosStudy$1' "$(id bd_study_A)")"
    contains "onglet Registre des traitements de la donnee de A" "Traitement securite A" oui \
      "$(bdl_tab 'ProcessingActivity$1' "$(id businessdata_A)")"
    expect "front/businessdataebiosvalue.form.php : lier a la valeur de l'etude de B" 403 \
      "$(bdl_ebios "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&plugin_grcmanager_ebiosvalues_id=$(id bd_value_B)")"
    expect "front/businessdataebiosvalue.form.php : retirer le lien de B" 403 \
      "$(bdl_ebios "purge=1&id=$(id bd_ebios_B)")"
    expect "front/processingactivity.form.php : relier la donnee de B" 403 \
      "$(bdl_gdpr "link_item=1&plugin_grcmanager_processingactivities_id=$(id processing_A)&itemtype=$BDL_DATA&items_id=$(id businessdata_B)")"
    expect "front/processingactivity.form.php : relier la donnee de A au traitement de B" 403 \
      "$(bdl_gdpr "link_item=1&plugin_grcmanager_processingactivities_id=$(id processing_B)&itemtype=$BDL_DATA&items_id=$(id businessdata_A)")"
    expect "front/processingactivity.form.php : type hors liste" 403 \
      "$(bdl_gdpr "link_item=1&plugin_grcmanager_processingactivities_id=$(id processing_A)&itemtype=Computer&items_id=$(id computer_A)")"
    if [ "$ROLE" = reader ]; then
      expect "front/businessdataebiosvalue.form.php : lier en lecture seule" 403 \
        "$(bdl_ebios "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&plugin_grcmanager_ebiosvalues_id=$(id bd_value_A)")"
      expect "front/businessdataebiosvalue.form.php : retirer en lecture seule" 403 \
        "$(bdl_ebios "purge=1&id=$(id bd_ebios_A)")"
      expect "front/processingactivity.form.php : delier la donnee en lecture seule" 403 \
        "$(bdl_gdpr "unlink_item=1&plugin_grcmanager_processingactivities_id=$(id processing_A)&itemtype=$BDL_DATA&items_id=$(id businessdata_A)")"
      contains "onglet Registre des traitements en lecture : pas de bouton pour marquer" 'name="is_personal_data"' non \
        "$(bdl_tab 'ProcessingActivity$1' "$(id businessdata_A)")"
    else
      contains "onglet Registre des traitements : proposition de marquer les donnees personnelles" 'name="is_personal_data"' oui \
        "$(bdl_tab 'ProcessingActivity$1' "$(id businessdata_A)")"
    fi
    ;;
  admin)
    expect "front/businessdataebiosvalue.form.php : ouvert directement" 400 "$(code "$P/businessdataebiosvalue.form.php")"
    expect "front/businessdataebiosvalue.form.php : lier sans jeton CSRF" 403 \
      "$(code -d "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_B)&plugin_grcmanager_ebiosvalues_id=$(id bd_value_A)" "$P/businessdataebiosvalue.form.php")"
    contains "onglet EBIOS RM de la donnee de B (super-admin)" "Etude donnees metier securite B" oui \
      "$(bdl_tab 'BusinessDataEbiosValue$1' "$(id businessdata_B)")"
    ;;
esac
