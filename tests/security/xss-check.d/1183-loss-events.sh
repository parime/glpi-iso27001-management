# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1183 : titre et description pieges d'un evenement de perte.
check "front/lossevent.php (registre des pertes)"     "$P/lossevent.php"
check "front/lossevent.form.php (fiche piegee)"       "$P/lossevent.form.php?id=$(xid lossevent_xss)"
check "onglet Evenements de perte du risque"          "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CLossEvent$1' "$(id risk)")"
check "onglet Evenements de perte de l'incident"      "$(tab PluginGrcmanagerSecurityIncident 'GlpiPlugin%5CGrcmanager%5CLossEvent$1' "$(id incident_A)")"
