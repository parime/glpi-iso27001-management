# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #924 : hote lu par API et reglages des plateformes de journaux pieges.
check "front/logcoverage.php (lecture par API)"                    "$P/logcoverage.php"
check "front/config.php?tab=connectors (Graylog, Elastic, Splunk)" "$P/config.php?tab=connectors"
