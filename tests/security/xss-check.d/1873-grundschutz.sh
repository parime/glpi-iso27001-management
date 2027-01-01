# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1873 : catalogue, objet cible d'IT-Grundschutz et verification pieges.
check "front/grundschutzobject.php (objets cibles)"      "$P/grundschutzobject.php"
check "front/grundschutzobject.form.php (objet piege)"   "$P/grundschutzobject.form.php?id=$(xid grundschutz_xss)"
check "front/risk.form.php (objet cible dans la liste)"  "$P/risk.form.php?id=$(id risk)"
for gs_tab in GrundschutzObject GrundschutzCheck GrundschutzObjectItem Risk; do
  check "objet cible piege, onglet $gs_tab" \
    "$(tab GlpiPlugin%5CGrcmanager%5CGrundschutzObject "GlpiPlugin%5CGrcmanager%5C$gs_tab\$1" "$(xid grundschutz_xss)")&gs_requirement=$(xid grundschutz_xss_requirement)"
done
