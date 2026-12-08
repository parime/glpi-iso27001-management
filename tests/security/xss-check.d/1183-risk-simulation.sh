# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1183, dernier lot : titre piege du risque de A (setup.php, jeu XSS), estime par
# setup.d/541-financial-estimate.php, repris par la simulation des pertes (tableau par risque et
# liste de la courbe) apres un calcul lance par le super-admin.
sim_token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//')
curl -s -o /dev/null -c "$JAR" -b "$JAR" -d run_simulation=1 --data-urlencode "_glpi_csrf_token=$sim_token" \
  "$P/risksimulation.php"
check "front/risksimulation.php (simulation des pertes)" "$P/risksimulation.php"
