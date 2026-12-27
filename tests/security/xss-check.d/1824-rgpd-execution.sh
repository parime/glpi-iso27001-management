# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1824 : nom de la personne concernee et titre de la demande pieges, dans l'onglet
# « Execution dans GLPI » et dans l'apercu de l'anonymisation.
check "onglet Execution dans GLPI d'une demande RGPD piegee" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDataSubjectRequest' 'GlpiPlugin%5CGrcmanager%5CDataSubjectExecution$1' "$(xid dsr_execution)")"
check "apercu de l'anonymisation d'une personne au nom piege" "$P/datasubjectexecution.form.php?preview=$(xid dsr_execution)"
