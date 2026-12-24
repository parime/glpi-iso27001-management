# shellcheck shell=bash
# Issue #1823 : activite d'un compte (droit des registres sensibles + lecture des utilisateurs).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/accountactivity.php
ACTIVITY="$P/accountactivity.php?users_id=$(id manager)&from=2026-01-01&to=2026-01-31"
case $ROLE in
  reader)
    page=$(body "$ACTIVITY")
    contains "activite du gestionnaire : ordinateur de A nomme" "PC securite A" oui "$page"
    contains "activite du gestionnaire : ordinateur de B jamais nomme" "PC securite B" non "$page"
    contains "activite du gestionnaire : ligne de B comptee" "grc-activity-hidden" oui "$page"
    expect "activite d'un compte de B seulement : refusee (redirection)" 302 \
      "$(code "$P/accountactivity.php?users_id=$(id user_activity_B)")"
    expect "activite : export CSV en lecture" 200 "$(code "$ACTIVITY&export=csv")"
    contains "activite : CSV sans l'ordinateur de B" "PC securite B" non "$(body "$ACTIVITY&export=csv")"
    expect "activite : joindre a un incident sans droit de modifier les incidents" 403 \
      "$(code -d "attach_to_incident=1&users_id=$(id manager)&incidents_id=$(id incident_A)&_glpi_csrf_token=$(csrf)" "$P/accountactivity.php")"
    ;;
  general)
    expect "front/accountactivity.php sans le droit des registres sensibles" 403 "$(code "$ACTIVITY")"
    ;;
  none)
    expect "front/accountactivity.php : export sans droit" 403 "$(code "$ACTIVITY&export=csv")"
    ;;
  admin)
    contains "activite du gestionnaire : super-admin" "PC securite A" oui "$(body "$ACTIVITY")"
    ;;
esac
