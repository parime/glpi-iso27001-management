# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1637 : historique des executions de sauvegarde (travail et nom de l'actif pieges).
check "historique des sauvegardes d'un actif" "$P/backupcoverage.php?history=Computer&id=$(xid backup_history_computer)"
