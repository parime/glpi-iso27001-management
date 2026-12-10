# shellcheck shell=bash
# Issue #1440 : tests automatiques d'une mesure (onglet « Tests automatiques », formulaire
# front/controlautotest.form.php, reglage d'escalade). Fragment charge par
# tests/security/access-matrix.sh (memes fonctions et variables). Aucune donnee n'est enregistree :
# seuls des envois refuses sont tentes.
P=${P:-$BASE/plugins/grcmanager/front}
auto_tab() { tab 'GlpiPlugin%5CGrcmanager%5CControl' 'GlpiPlugin%5CGrcmanager%5CControlAutoTest$1' "$(id control)"; }

case $ROLE in
  reader|general|admin)
    contains "onglet Tests automatiques de la mesure : lisible" 'id="grc-control-auto-tests"' oui "$(auto_tab)" ;;
  none)
    contains "onglet Tests automatiques de la mesure : sans droit" 'id="grc-control-auto-tests"' non "$(auto_tab)" ;;
esac
# Sans le droit des registres sensibles, aucun indicateur n'est propose (ni sa valeur montree).
case $ROLE in
  general)
    contains "onglet Tests automatiques : aucun indicateur sans registres sensibles" \
      'name="plugin_grcmanager_riskindicators_id"' non "$(auto_tab)" ;;
esac

# Creer, relever, supprimer un test : droit de modifier la mesure, avec le jeton CSRF.
case $ROLE in
  none|reader)
    expect "front/controlautotest.form.php : ajouter un test sans droit de modifier la mesure" 403 \
      "$(code -d "add=1&plugin_grcmanager_controls_id=$(id control)&plugin_grcmanager_riskindicators_id=1&_glpi_csrf_token=$(csrf)" "$P/controlautotest.form.php")"
    expect "front/controlautotest.form.php : relever un test sans droit" 403 \
      "$(code -d "evaluate=1&id=1&_glpi_csrf_token=$(csrf)" "$P/controlautotest.form.php")"
    expect "front/controlautotest.form.php : supprimer un test sans droit" 403 \
      "$(code -d "purge=1&id=1&_glpi_csrf_token=$(csrf)" "$P/controlautotest.form.php")" ;;
esac
expect "front/controlautotest.form.php : ajouter un test sans jeton CSRF" 403 \
  "$(code -d "add=1&plugin_grcmanager_controls_id=$(id control)&plugin_grcmanager_riskindicators_id=1" "$P/controlautotest.form.php")"

# Reglage d'escalade : droit de modifier la configuration du plugin.
case $ROLE in
  none|reader)
    expect "front/config.php : escalade des tests automatiques sans droit" 403 \
      "$(code -d "update_controlautotest_settings=1&controlautotest_escalation_days=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
