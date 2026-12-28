# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1878 : systeme, risque et raison pieges dans la grille des risques d'IA.
check "front/aisystemrisk.php (grilles de risques d'IA)" "$P/aisystemrisk.php"
check "front/aisystemrisk.php (grille piegee)" "$P/aisystemrisk.php?id=$(xid aisystem_1878_xss)"
check "front/aisystemrisk.php (point piege)" \
  "$P/aisystemrisk.php?id=$(xid aisystem_1878_xss)&topic=%3Csvg%2Fonload%3Dalert('xss-canary')%3E"
