# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1879 : motif, conclusion, justification et version figee pieges d'une evaluation RED.
check "front/redassessment.php (liste des produits)"        "$P/redassessment.php"
check "front/redassessment.php (evaluation piegee)"         "$P/redassessment.php?id=$(xid craproduct_xss)"
check "front/redassessment.php (version figee piegee)"      "$P/redassessment.php?id=$(xid craproduct_xss)&version=1"
