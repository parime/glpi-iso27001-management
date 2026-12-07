# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #857 : compte, import et constat cloud pieges (page de la securite du cloud public, detail
# du constat, preuve A.5.23).
check "front/cloudsecurity.php"                    "$P/cloudsecurity.php?status=all"
check "front/cloudsecurity.php (detail)"           "$P/cloudsecurity.php?finding=$(xid cloud_xss_finding)"
check "preuve securite du cloud public (A.5.23)"   "$P/control.form.php?id=$(xid control_a523)"
