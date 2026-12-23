# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables), apres
# 1506-aspects-environnementaux.sh dont il reprend xss_standards_1506.
# Issue #1506 (lot 2) : situation d'urgence environnementale piegee, liste et fiche, ainsi que la fiche
# de l'aspect lie (son libelle y est repris). ISO 14001 activee le temps des controles.
xss_standards_1506 iso27001 iso14001 gdpr
check "front/environmentalemergency.php" "$BASE/plugins/grcmanager/front/environmentalemergency.php"
check "fiche d'une situation d'urgence environnementale" \
  "$BASE/plugins/grcmanager/front/environmentalemergency.form.php?id=$(id environmental_emergency_A)"
check "nouvelle situation d'urgence preremplie depuis l'aspect" \
  "$BASE/plugins/grcmanager/front/environmentalemergency.form.php?environmentalaspects_id=$(id environmental_aspect_A)"
xss_standards_1506 iso27001 gdpr
