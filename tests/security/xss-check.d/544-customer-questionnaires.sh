# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #544 : reponse de la bibliotheque et questionnaire client pieges.
check "front/questionnaireanswer.php (bibliotheque des reponses)"      "$P/questionnaireanswer.php"
check "front/questionnaireanswer.form.php (reponse piegee)"            "$P/questionnaireanswer.form.php?id=$(xid qanswer_xss)"
check "onglet Versions de la reponse piegee" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CQuestionnaireAnswer' 'GlpiPlugin%5CGrcmanager%5CQuestionnaireAnswer$1' "$(xid qanswer_xss)")"
check "front/customerquestionnaire.php (questionnaires des clients)"   "$P/customerquestionnaire.php"
check "front/customerquestionnaire.form.php (questionnaire piege)"     "$P/customerquestionnaire.form.php?id=$(xid cquestionnaire_xss)"
check "onglet Questions du questionnaire piege" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CCustomerQuestionnaire' 'GlpiPlugin%5CGrcmanager%5CCustomerQuestionnaire$1' "$(xid cquestionnaire_xss)")"
check "front/customerquestionnaireanswer.php (reponses piegees)"       "$P/customerquestionnaireanswer.php?id=$(xid cquestionnaire_xss)"
check "onglet Questionnaires clients du fournisseur" \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CCustomerQuestionnaire$1' "$(id supplier)")"
