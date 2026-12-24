# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1810 : periode des preuves ISO/IEC 20000-1 piegee dans l'adresse (jamais restituee).
check "front/referentiels.php (periode ISO 20000 piegee)" \
  "$P/referentiels.php?iso20000_period=%3Csvg%2Fonload%3Dalert('xss-canary')%3E#iso20000-evidence"
