# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #856 : nom decouvert, emetteur, commentaire de revue et service importe pieges.
check "front/attacksurface.php"               "$P/attacksurface.php"
check "preuve surface d'attaque (A.5.9)"      "$P/control.form.php?id=$(xid control_a59)"
check "configuration, Connecteurs"            "$P/config.php?tab=connectors"
