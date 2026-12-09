# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #882 : politique piegee a blocs conditionnels (apercu des blocs, texte rendu, onglet Approbation).
check "fiche d'une politique conditionnelle"   "$P/policy.form.php?id=$(xid policy_conditional)"
check "onglet approbation conditionnelle"      "$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicyVersion$1' "$(xid policy_conditional)")"
