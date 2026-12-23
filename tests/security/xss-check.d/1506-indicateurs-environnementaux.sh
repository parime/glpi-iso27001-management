# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables), apres
# 1506-aspects-environnementaux.sh dont il reprend xss_standards_1506.
# Issue #1506 (lot 3) : indicateur environnemental piege, liste et fiche, ainsi que la fiche preremplie
# depuis l'aspect lie. ISO 14001 activee le temps des controles.
xss_standards_1506 iso27001 iso14001 gdpr
check "front/environmentalindicator.php" "$BASE/plugins/grcmanager/front/environmentalindicator.php"
check "fiche d'un indicateur environnemental" \
  "$BASE/plugins/grcmanager/front/environmentalindicator.form.php?id=$(id environmental_indicator_A)"
check "nouvel indicateur prerempli depuis l'aspect" \
  "$BASE/plugins/grcmanager/front/environmentalindicator.form.php?environmentalaspects_id=$(id environmental_aspect_A)"
xss_standards_1506 iso27001 gdpr
