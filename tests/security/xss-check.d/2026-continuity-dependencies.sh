# shellcheck shell=bash
# Issue #2026 : dependance piegee d'un plan de continuite, propositions de la cartographie. Fragment
# charge par tests/security/xss-check.sh.
check "onglet Dependances (plan piege)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CContinuityPlan 'GlpiPlugin%5CGrcmanager%5CContinuityPlanDependency$1' "$(xid continuityplan)")"
check "front/continuityplanapproval.php" "$P/continuityplanapproval.php"
