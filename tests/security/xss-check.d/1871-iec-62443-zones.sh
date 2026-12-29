# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1871 : zone et conduit IEC 62443 pieges.
check "front/iec62443zone.php (zones et conduits)"      "$P/iec62443zone.php"
check "front/iec62443zone.form.php (zone piegee)"       "$P/iec62443zone.form.php?id=$(xid iec62443_zone_xss)"
check "front/iec62443zone.form.php (conduit piege)"     "$P/iec62443zone.form.php?id=$(xid iec62443_conduit_xss)"
check "front/risk.form.php (zone piegee dans la liste)" "$P/risk.form.php?id=$(id risk)"
for iec_tab in Iec62443Zone Iec62443ZoneItem Risk; do
  check "zone IEC 62443 piegee, onglet $iec_tab" \
    "$(tab GlpiPlugin%5CGrcmanager%5CIec62443Zone "GlpiPlugin%5CGrcmanager%5C$iec_tab\$1" "$(xid iec62443_zone_xss)")"
done
