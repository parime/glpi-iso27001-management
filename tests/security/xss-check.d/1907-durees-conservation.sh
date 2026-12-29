# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1907 : ligne du referentiel des durees, document a echeance et exception pieges.
check "front/retentionrule.php (referentiel piege)" "$P/retentionrule.php"
check "front/retentionrule.php (document a echeance piege)" "$P/retentionrule.php?rule=$(xid retention_xss)"
check "front/retentionrule.php (exception piegee)" \
  "$P/retentionrule.php?rule=$(xid retention_xss)&view=exceptions&except=$(xid retention_doc_exception)"
check "front/config.php?tab=people (ligne piegee ouverte)" \
  "$P/config.php?tab=people&retention_rule=$(xid retention_xss)"
check "front/processingactivity.form.php (ligne piegee reliee)" "$P/processingactivity.form.php?id=$(xid processing)"
