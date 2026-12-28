# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1894 : onglet « Classification DORA » de l'incident de A (motif et textes libres pieges), rapport
# post-incident qui reprend le motif, et cadre des seuils internes.
check "onglet Classification DORA" \
  "$(tab PluginGrcmanagerSecurityIncident 'GlpiPlugin%5CGrcmanager%5CDoraClassification$1' "$(id incident_A)")"
check "reglage des seuils internes DORA" "$P/config.php?tab=risks"
