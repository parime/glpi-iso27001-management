# shellcheck shell=bash
# Issue #945 : disponibilite mesuree des hotes (entite A seulement) et carte du tableau de bord
# « actifs critiques non supervises », videe sans les droits de la page.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
nms_card() {
  body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_nms_unmonitored_critical&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice&args%5Bforce%5D=1"
}
case $ROLE in
  reader)
    page=$(body "$P/zabbixmonitoring.php")
    contains "supervision NMS : disponibilite mesuree de l'hote de A" "99.50 %" oui "$page"
    contains "supervision NMS : rien de la mesure de B" "12.34 %" non "$page"
    contains "carte actifs critiques non supervises : lien vers la page" "zabbixmonitoring.php" oui "$(nms_card)"
    ;;
  none)
    contains "carte actifs critiques non supervises : videe sans droit" "zabbixmonitoring.php" non "$(nms_card)"
    ;;
esac
