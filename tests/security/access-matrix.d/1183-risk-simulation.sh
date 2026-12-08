# shellcheck shell=bash
# Issue #1183, dernier lot : simulation des pertes (Monte-Carlo). Lecture avec le droit du registre
# des risques (registre sensible) ; l'ouverture de la page n'ecrit rien. Le calcul, qui enregistre
# son resultat pour les entites de la session, demande le droit de modifier le registre des risques
# et le jeton CSRF verifie par GLPI. Le risque de B n'est jamais nomme aux profils de A.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/risksimulation.php
case $ROLE in
  general) expect "front/risksimulation.php : sans le droit des risques" 403 "$(code "$P/risksimulation.php")" ;;
esac
expect "front/risksimulation.php : calcul sans jeton CSRF" 403 "$(code -d "run_simulation=1" "$P/risksimulation.php")"
case $ROLE in
  none|general|reader)
    expect "front/risksimulation.php : calcul sans le droit de modifier les risques" 403 \
      "$(code -d "run_simulation=1&_glpi_csrf_token=$(csrf)" "$P/risksimulation.php")" ;;
  limited|admin)
    expect "front/risksimulation.php : calcul lance" 302 \
      "$(code -d "run_simulation=1&_glpi_csrf_token=$(csrf)" "$P/risksimulation.php")"
    sim_page=$(curl -s -c "$JAR" -b "$JAR" "$P/risksimulation.php")
    contains "simulation des pertes : risque de A" '>Risque securite</a>' oui "$sim_page"
    contains "simulation des pertes : risque de B" '>Risque securite B</a>' $SEE_B "$sim_page" ;;
esac
