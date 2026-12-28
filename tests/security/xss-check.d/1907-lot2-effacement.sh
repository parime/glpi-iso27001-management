# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1907, lot 2 : proces-verbal et apercu d'effacement pieges.
check "front/retentiondisposal.php (proces-verbal piege)" "$P/retentiondisposal.php?id=$(xid disposal_report)"
check "front/retentiondisposal.php (apercu piege)" "$P/retentiondisposal.php?id=$(xid disposal_preview)"
