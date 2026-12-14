# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1493 : postes d'un logiciel surveille dont le produit et le logiciel installe sont pieges.
check "front/parksoftwaremachines.php (produit piege)" "$P/parksoftwaremachines.php?id=$(xid product)"
