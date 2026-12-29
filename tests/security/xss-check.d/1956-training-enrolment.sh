# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1956 : formations en attente (titre, description et lieu pieges) sur l'accueil et dans
# « Mes formations » ; un lieu en javascript: reste un texte.
check "accueil : formations en attente" "$(tab Central 'Central$1' 0)"
check "Mes formations : informations de la formation" "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CTrainingQuiz$1' 2)"
if curl -s -c "$JAR" -b "$JAR" -H 'X-Requested-With: XMLHttpRequest' \
  "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CTrainingQuiz$1' 2)" | grep -qiE "href=[\"']?[[:space:]]*javascript:alert\(1956"; then
  echo "::error::Mes formations : lien javascript: cliquable"; FAIL=1
fi
