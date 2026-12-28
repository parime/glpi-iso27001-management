# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1885 : note d'une exigence du CMMC piegee, dans le tableau et dans le formulaire.
check "front/cmmcregister.php" "$P/cmmcregister.php"
check "evaluation d'une exigence du CMMC" "$P/cmmcregister.php?code=AC.L1-b.1.i"
check "front/nist80053register.php" "$P/nist80053register.php"
