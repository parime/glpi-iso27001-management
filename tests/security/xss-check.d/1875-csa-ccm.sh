# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1875 : reponse CAIQ de A et fichier importe pieges.
check "front/ccmanswer.php (registre)" "$P/ccmanswer.php?entities_id=$(id ccm_entity_A)"
check "front/ccmanswer.form.php (fiche piegee)" "$P/ccmanswer.form.php?id=$(id ccm_A)"
check "configuration : fichier CCM piege" "$P/config.php?tab=frameworks"
