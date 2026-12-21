# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1448 (lot 2) : projection de l'evaluation ISO 27001 sur le NIST CSF a travers une table piegee.
check "front/frameworkmapping.php?from&to (projection)" "$P/frameworkmapping.php?from=iso27001&to=nist_csf"
