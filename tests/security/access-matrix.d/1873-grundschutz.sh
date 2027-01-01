# shellcheck shell=bash
# Issue #1873 : objets cibles d'IT-Grundschutz, avec le droit de la rubrique Reglementations et l'entite de
# chaque fiche. Un equipement ou un risque n'est nomme qu'a qui peut le lire. Les profils none, reader et
# general n'ecrivent rien ; les autres remettent les valeurs du jeu de donnees.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
gs_form="$P/grundschutzobject.form.php"
gs_a=$(id grundschutz_A)
gs_b=$(id grundschutz_B)
gs_req=$(id grundschutz_requirement)
gs_type='GlpiPlugin%5CGrcmanager%5CGrundschutzObject'
gs_new="add=1&name=Interdit&plugin_grcmanager_customframeworks_id=$(id grundschutz_framework)&categories[]=Serveurs"
gs_export="$P/grundschutzobject.export.php"
readable front/grundschutzobject.php "front/grundschutzobject.form.php?id=$gs_a" \
  "front/grundschutzobject.export.php?format=csv&id=$gs_a" "front/grundschutzobject.export.php?format=pdf&id=$gs_a"
case $ROLE in
  none|reader)
    expect "creer un objet cible sans droit" 403 "$(code -d "$gs_new&_glpi_csrf_token=$(csrf)" "$gs_form")"
    expect "formulaire d'un nouvel objet cible sans droit" 403 "$(code "$gs_form")"
    for gs_action in "update=1&name=Interdit" "purge=1" "save_check=1&gs_requirement=$gs_req&status=compliant" \
      "save_checks=1&requirements[]=$gs_req&status=compliant" \
      "link_item=1&itemtype=Computer&items_id=$(id computer_A)" "unlink_item=1&link_id=1" "propose_risk=1"; do
      expect "objet cible, $gs_action, sans droit de modifier" 403 \
        "$(code -d "$gs_action&id=$gs_a&_glpi_csrf_token=$(csrf)" "$gs_form")"
    done
    ;;
  limited|admin)
    expect "objet cible, entite B" "$DENY" "$(code "$gs_form?id=$gs_b")"
    expect "export d'un objet cible, entite B" "$DENY" "$(code "$gs_export?format=csv&id=$gs_b")"
    expect "verifier une exigence de A" 302 \
      "$(code -d "save_check=1&id=$gs_a&gs_requirement=$gs_req&status=compliant&_glpi_csrf_token=$(csrf)" "$gs_form")"
    expect "verifier une exigence sans jeton CSRF" 403 \
      "$(code -d "save_check=1&id=$gs_a&gs_requirement=$gs_req&status=compliant" "$gs_form")"
    ;;
esac
if [ "$ROLE" = limited ]; then
  for gs_action in "update=1&name=Interdit" "purge=1" "save_check=1&gs_requirement=$gs_req&status=compliant" \
    "link_item=1&itemtype=Computer&items_id=$(id computer_A)" "propose_risk=1"; do
    expect "objet cible de B, $gs_action" 403 \
      "$(code -d "$gs_action&id=$gs_b&_glpi_csrf_token=$(csrf)" "$gs_form")"
  done
fi
GS_A=oui; [ "$ROLE" = none ] && GS_A=non
gs_list=$(body "$P/grundschutzobject.php")
contains "liste : objet cible de A" "Objet cible securite A" "$GS_A" "$gs_list"
contains "liste : objet cible de B" "Objet cible securite B" "$SEE_B" "$gs_list"
gs_checks=$(tab "$gs_type" 'GlpiPlugin%5CGrcmanager%5CGrundschutzCheck$1' "$gs_a")
contains "verification de l'objet de A" "Seconde exigence GS securite" "$GS_A" "$gs_checks"
gs_checks=$(tab "$gs_type" 'GlpiPlugin%5CGrcmanager%5CGrundschutzCheck$1' "$gs_b")
contains "verification de l'objet de B" "Seconde exigence GS securite" "$SEE_B" "$gs_checks"
gs_items=$(tab "$gs_type" 'GlpiPlugin%5CGrcmanager%5CGrundschutzObjectItem$1' "$gs_a")
contains "elements de l'objet : ordinateur de A" "PC securite A" "$GS_A" "$gs_items"
contains "elements de l'objet : ordinateur de B" "PC securite B" "$SEE_B" "$gs_items"
# Le profil general n'a pas le droit du registre des risques.
GS_RISK=non; case $ROLE in reader|limited|admin) GS_RISK=oui ;; esac
gs_risks=$(tab "$gs_type" "$gs_type\$1" "$gs_a")
contains "risques de l'objet : risque de A" "Risque taxonomie securite A" $GS_RISK "$gs_risks"
contains "risques de l'objet : risque de B" "Risque taxonomie securite B" "$SEE_B" "$gs_risks"
# Lien retour sur l'ordinateur rattache : l'objet cible n'est nomme qu'a qui peut le lire.
gs_back=$(tab Computer 'GlpiPlugin%5CGrcmanager%5CGrundschutzObjectItem$1' "$(id computer_A)")
contains "ordinateur de A : objet cible de A" "Objet cible securite A" "$GS_A" "$gs_back"
