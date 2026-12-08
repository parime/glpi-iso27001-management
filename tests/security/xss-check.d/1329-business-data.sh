# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1329 : donnee metier piegee (nom, description, commentaires des liens) : liste, fiche,
# onglets de la donnee, onglet du processus, onglet de l'ordinateur et cartographie.
check "front/businessdata.php" "$P/businessdata.php"
check "front/businessdata.form.php (donnee piegee)" "$P/businessdata.form.php?id=$(xid businessdata)"
check "onglet Processus metier (donnee piegee)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessData 'GlpiPlugin%5CGrcmanager%5CBusinessDataProcess$1' "$(xid businessdata)")"
check "onglet Stockage et traitement (donnee piegee)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessData 'GlpiPlugin%5CGrcmanager%5CBusinessDataItem$1' "$(xid businessdata)")"
check "onglet Donnees metier du processus piege" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessProcess 'GlpiPlugin%5CGrcmanager%5CBusinessDataProcess$1' "$(xid process)")"
check "onglet Donnees metier de l'ordinateur de A" \
  "$(tab Computer 'GlpiPlugin%5CGrcmanager%5CBusinessDataItem$1' "$(id computer_A)")"
check "cartographie depuis la donnee piegee" \
  "$P/cartography.php?itemtype=GlpiPlugin%5CGrcmanager%5CBusinessData&items_id=$(xid businessdata)&direction=down"
