# shellcheck shell=bash
# Issue #1871 : zones et conduits IEC 62443, avec le droit de la rubrique Reglementations et l'entite de
# chaque fiche. Un equipement ou un risque n'est nomme qu'a qui peut le lire. Les profils none, reader et
# general n'ecrivent rien ; les autres remettent les valeurs du jeu de donnees.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
zone_form="$P/iec62443zone.form.php"
zone_a=$(id iec62443_zone_A)
zone_b=$(id iec62443_zone_B)
zone_type='GlpiPlugin%5CGrcmanager%5CIec62443Zone'
readable front/iec62443zone.php "front/iec62443zone.form.php?id=$zone_a" \
  "front/iec62443zone.form.php?id=$(id iec62443_conduit_A)"
case $ROLE in
  none|reader)
    expect "creer une zone IEC 62443 sans droit" 403 \
      "$(code -d "add=1&kind=zone&name=Interdit&_glpi_csrf_token=$(csrf)" "$zone_form")"
    expect "formulaire d'une nouvelle zone sans droit" 403 "$(code "$zone_form?kind=zone")"
    for zone_action in "update=1&name=Interdit" "purge=1" "link_item=1&itemtype=Computer&items_id=$(id computer_A)" \
      "unlink_item=1&link_id=1" "propose_risk=1"; do
      expect "zone IEC 62443, $zone_action, sans droit de modifier" 403 \
        "$(code -d "$zone_action&id=$zone_a&_glpi_csrf_token=$(csrf)" "$zone_form")"
    done
    ;;
  limited|admin)
    expect "zone IEC 62443, entite B" "$DENY" "$(code "$zone_form?id=$zone_b")"
    expect "modifier une zone IEC 62443 de A" 302 \
      "$(code -d "update=1&id=$zone_a&achieved_levels[1]=1&_glpi_csrf_token=$(csrf)" "$zone_form")"
    expect "modifier une zone IEC 62443 sans jeton CSRF" 403 "$(code -d "update=1&id=$zone_a" "$zone_form")"
    ;;
esac
if [ "$ROLE" = limited ]; then
  for zone_action in "update=1&name=Interdit" "purge=1" "link_item=1&itemtype=Computer&items_id=$(id computer_A)" \
    "propose_risk=1"; do
    expect "zone IEC 62443 de B, $zone_action" 403 \
      "$(code -d "$zone_action&id=$zone_b&_glpi_csrf_token=$(csrf)" "$zone_form")"
  done
fi
ZONE_A=oui; [ "$ROLE" = none ] && ZONE_A=non
zone_list=$(body "$P/iec62443zone.php")
contains "liste : zone de A" "Zone commande securite A" "$ZONE_A" "$zone_list"
contains "liste : zone de B" "Zone commande securite B" "$SEE_B" "$zone_list"
zone_items=$(tab "$zone_type" 'GlpiPlugin%5CGrcmanager%5CIec62443ZoneItem$1' "$zone_a")
contains "equipements de la zone : ordinateur de A" "PC securite A" "$ZONE_A" "$zone_items"
contains "equipements de la zone : ordinateur de B" "PC securite B" "$SEE_B" "$zone_items"
# Le profil general n'a pas le droit du registre des risques.
ZONE_RISK=non; case $ROLE in reader|limited|admin) ZONE_RISK=oui ;; esac
zone_gaps=$(tab "$zone_type" "$zone_type\$1" "$zone_a")
contains "ecarts de la zone : risque de A" "Risque taxonomie securite A" $ZONE_RISK "$zone_gaps"
contains "ecarts de la zone : risque de B" "Risque taxonomie securite B" "$SEE_B" "$zone_gaps"
