# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1269 : compte de plateforme de conteneurs piege dans la campagne de revue des acces de A.
check "onglet comptes des plateformes de conteneurs (revue des acces)" \
  "$(tab GlpiPlugin%5CGrcmanager%5CAccessReview 'GlpiPlugin%5CGrcmanager%5CAccessReviewContainerAccount$1' "$(id campaign_A)")"
