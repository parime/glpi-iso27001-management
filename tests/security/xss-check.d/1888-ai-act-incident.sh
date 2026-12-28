# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1888 : systeme d'IA au nom piege, lie a l'incident de A (incident grave de l'AI Act), et cadre
# de reglage de la page du plugin.
# La fiche de l'incident est servie par ajax/common.tabs.php, pas par la page elle-meme.
check "incident de A lie a un systeme d'IA piege" \
  "$(tab PluginGrcmanagerSecurityIncident 'PluginGrcmanagerSecurityIncident$main' "$(id incident_A)")"
check "reglage des incidents graves de l'AI Act"  "$P/config.php?tab=risks"
