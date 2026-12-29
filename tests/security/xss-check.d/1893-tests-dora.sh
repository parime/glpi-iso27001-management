# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1893 : test DORA et TLPT pieges : programme, listes, fiches, constats et preuves.
check "front/doratest.php" "$P/doratest.php?programme_year=2026"
check "fiche d'un test DORA" "$P/doratest.form.php?id=$(id doratest_A)"
check "front/doratlpt.php" "$P/doratlpt.php"
check "fiche d'un TLPT" "$P/doratlpt.form.php?id=$(id doratlpt_A)"
check "preuves DORA des referentiels" "$P/referentiels.php"
