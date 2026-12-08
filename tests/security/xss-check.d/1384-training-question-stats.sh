# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1384 : titre de formation, question, theme et reponse fausse pieges sur la page des
# statistiques par question (le CSV n'est pas du HTML : il est neutralise contre les formules).
check "Statistiques par question"           "$P/trainingquestion.stats.php?trainings_id=$(xid training_stats)"
