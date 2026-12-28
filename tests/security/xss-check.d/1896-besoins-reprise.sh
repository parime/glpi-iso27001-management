# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1896 : palier, site de repli et commentaires pieges dans l'onglet Ressources de reprise.
check "onglet Ressources de reprise du processus piege" \
  "$(tab GlpiPlugin%5CGrcmanager%5CBusinessProcess 'GlpiPlugin%5CGrcmanager%5CRecoveryResource$1' "$(xid process)")"
