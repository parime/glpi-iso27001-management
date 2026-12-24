# shellcheck shell=bash
# Issue #1825 : usages d'IA reperes sur le parc. Droits du registre des systemes d'IA et lecture des
# logiciels, dans les entites de la session ; ticket avec le droit natif de creer un ticket, jeton
# CSRF verifie par GLPI ; catalogue modifiable avec la modification de la rubrique Reglementations.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/aitoolusage.php
see_ai_usage=non; case $ROLE in reader|limited|general|admin) see_ai_usage=oui ;; esac
ai_usage=$(curl -s -c "$JAR" -b "$JAR" "$P/aitoolusage.php")
contains "usages d'IA : logiciel de A" "Ollama securite A" $see_ai_usage "$ai_usage"
contains "usages d'IA : logiciel de B" "Ollama securite B" $SEE_B "$ai_usage"
expect "front/aitoolusage.php : ticket sans jeton CSRF" 403 \
  "$(code -d "open_ai_tool_ticket=1&ai_tool_id=1" "$P/aitoolusage.php")"
case $ROLE in
  none)
    expect "front/aitoolusage.php : ticket sans droit" 403 \
      "$(code -d "open_ai_tool_ticket=1&ai_tool_id=1&_glpi_csrf_token=$(csrf)" "$P/aitoolusage.php")"
    expect "front/config.php : catalogue des outils d'IA sans droit" 403 \
      "$(code -d "add_ai_tool=1&ai_tool_name=x&ai_tool_terms=x&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  reader)
    expect "front/config.php : ajout au catalogue des outils d'IA en lecture seule" 403 \
      "$(code -d "add_ai_tool=1&ai_tool_name=x&ai_tool_terms=x&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
