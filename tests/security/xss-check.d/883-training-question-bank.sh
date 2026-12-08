# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #883 : question, theme et reponses pieges (banque, quiz en cours) et titre piege d'une
# session de cycle (historique des cycles).
check "onglet Banque de questions"          "$(tab GlpiPlugin%5CGrcmanager%5CTraining 'GlpiPlugin%5CGrcmanager%5CTrainingQuestion$1' "$(xid training)")"
check "onglet Sessions : cycles"            "$(tab GlpiPlugin%5CGrcmanager%5CTraining 'GlpiPlugin%5CGrcmanager%5CTrainingSession$1' "$(xid training)")"
check "Mes formations : quiz en cours"      "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CTrainingQuiz$1' 2)"
