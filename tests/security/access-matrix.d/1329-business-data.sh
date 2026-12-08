# shellcheck shell=bash
# Issue #1329 : registre des donnees metier (Assistance > Crise et continuite). Droit de la
# continuite et entite de la donnee : liste et fiche refusees sans ce droit, lecture seule pour le
# lecteur, une donnee de B n'est ni nommee ni ouverte hors super-admin. Lier une donnee a un
# processus ou a un element exige de pouvoir modifier la donnee (ou le processus) et de lire l'autre.
# Pages : front/businessdata.php, front/businessdata.form.php, front/businessdataprocess.form.php,
# front/businessdataitem.form.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/businessdata.php
bd_tab() { # onglet, id de la donnee
  tab GlpiPlugin%5CGrcmanager%5CBusinessData "GlpiPlugin%5CGrcmanager%5C$1" "$2"
}
bd_link() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/businessdataprocess.form.php"
}
bd_item() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/businessdataitem.form.php"
}
case $ROLE in
  none|general)
    expect "front/businessdata.form.php : donnee de A sans le droit de la continuite" 403 \
      "$(code "$P/businessdata.form.php?id=$(id businessdata_A)")"
    expect "front/businessdataprocess.form.php : lier sans le droit de la continuite" 403 \
      "$(bd_link "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&plugin_grcmanager_businessprocesses_id=$(id process_A)")"
    expect "front/businessdataitem.form.php : lier sans le droit de la continuite" 403 \
      "$(bd_item "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&itemtype=Computer&items_id=$(id computer_A)")"
    contains "onglet Donnees metier du processus A : rien" "Donnee metier securite A" non \
      "$(tab GlpiPlugin%5CGrcmanager%5CBusinessProcess 'GlpiPlugin%5CGrcmanager%5CBusinessDataProcess$1' "$(id process_A)")"
    contains "onglet Donnees metier de l'ordinateur de A : rien" "Donnee metier securite A" non \
      "$(tab Computer 'GlpiPlugin%5CGrcmanager%5CBusinessDataItem$1' "$(id computer_A)")"
    ;;
  reader|limited)
    expect "front/businessdata.form.php : donnee de A" 200 "$(code "$P/businessdata.form.php?id=$(id businessdata_A)")"
    expect "front/businessdata.form.php : donnee de B (autre entite)" 403 \
      "$(code "$P/businessdata.form.php?id=$(id businessdata_B)")"
    data_list=$(body "$P/businessdata.php")
    contains "liste des donnees metier : donnee de A" "Donnee metier securite A" oui "$data_list"
    contains "liste des donnees metier : donnee de B" "Donnee metier securite B" non "$data_list"
    contains "onglet Donnees metier du processus A" "Donnee metier securite A" oui \
      "$(tab GlpiPlugin%5CGrcmanager%5CBusinessProcess 'GlpiPlugin%5CGrcmanager%5CBusinessDataProcess$1' "$(id process_A)")"
    contains "onglet Processus metier de la donnee de A" "Usage securite A" oui \
      "$(bd_tab 'BusinessDataProcess$1' "$(id businessdata_A)")"
    contains "onglet Stockage et traitement de la donnee de B : rien" "Stockage securite" non \
      "$(bd_tab 'BusinessDataItem$1' "$(id businessdata_B)")"
    expect "front/businessdataprocess.form.php : lier la donnee de B" 403 \
      "$(bd_link "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_B)&plugin_grcmanager_businessprocesses_id=$(id process_A)")"
    expect "front/businessdataprocess.form.php : retirer le lien de B" 403 \
      "$(bd_link "purge=1&id=$(id businessdataprocess_B)")"
    expect "front/businessdataitem.form.php : lier un element a la donnee de B" 403 \
      "$(bd_item "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_B)&itemtype=Computer&items_id=$(id computer_A)")"
    if [ "$ROLE" = reader ]; then
      expect "front/businessdata.form.php : creer en lecture seule" 403 \
        "$(code -d "add=1&name=securite&_glpi_csrf_token=$(csrf)" "$P/businessdata.form.php")"
      expect "front/businessdata.form.php : modifier en lecture seule" 403 \
        "$(code -d "update=1&id=$(id businessdata_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$P/businessdata.form.php")"
      expect "front/businessdataprocess.form.php : retirer un lien en lecture seule" 403 \
        "$(bd_link "purge=1&id=$(id businessdataprocess_A)")"
      expect "front/businessdataitem.form.php : retirer un element en lecture seule" 403 \
        "$(bd_item "purge=1&id=$(id businessdataitem_A)")"
    else
      contains "onglet Stockage et traitement de la donnee de A" "Stockage securite A" oui \
        "$(bd_tab 'BusinessDataItem$1' "$(id businessdata_A)")"
    fi
    ;;
  admin)
    expect "front/businessdata.form.php : donnee de B (super-admin)" 200 \
      "$(code "$P/businessdata.form.php?id=$(id businessdata_B)")"
    contains "front/crisiscontinuity.php : carte vers les donnees metier" "front/businessdata.php" oui \
      "$(body "$P/crisiscontinuity.php")"
    contains "cartographie depuis la donnee de A : couche des donnees metier" "Donnee metier securite A" oui \
      "$(body "$P/cartography.php?itemtype=GlpiPlugin%5CGrcmanager%5CBusinessData&items_id=$(id businessdata_A)&direction=down")"
    expect "front/businessdataprocess.form.php : ouvert directement" 400 "$(code "$P/businessdataprocess.form.php")"
    expect "front/businessdataitem.form.php : ouvert directement" 400 "$(code "$P/businessdataitem.form.php")"
    expect "front/businessdataprocess.form.php : lier sans jeton CSRF" 403 \
      "$(code -d "add=1&plugin_grcmanager_businessdatas_id=$(id businessdata_A)&plugin_grcmanager_businessprocesses_id=$(id process_B)" "$P/businessdataprocess.form.php")"
    ;;
esac
