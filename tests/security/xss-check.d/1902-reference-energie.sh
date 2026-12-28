# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1902 : variable, reference validee et changement majeur pieges : onglet de l'indicateur et son
# graphique. ISO 50001 est activee le temps du controle ; xss_standards_1812 vient de 1812-energie.sh.
xss_standards_1812 iso27001 iso50001 gdpr
check "indicateur energetique, onglet Reference normalisee" \
  "$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/x.php&_itemtype=GlpiPlugin%5CGrcmanager%5CEnergyIndicator&_glpi_tab=GlpiPlugin%5CGrcmanager%5CEnergyNormalisation\$1&id=$(id energy_indicator_A)"
xss_standards_1812 iso27001 gdpr
