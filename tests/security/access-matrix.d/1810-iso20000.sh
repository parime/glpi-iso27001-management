# shellcheck shell=bash
# Issue #1810 : ISO/IEC 20000-1 (coche par setup.d/1810-iso20000.php). Page des referentiels, sous le
# droit de la rubrique Reglementations : carte des exigences et tableau des preuves tirees de GLPI
# pour le lecteur et le super-admin ; periode hors liste ramenee a la valeur par defaut ; le lecteur,
# sans le droit de lire tous les tickets, voit un cadenas et pas de lien vers la recherche des
# incidents, mais celle des changements (droit de lire tous les changements). Le profil sans droit reste refuse (liste READABLE). Fragment charge par
# tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader|admin)
    page=$(body "$P/referentiels.php")
    contains "front/referentiels.php : carte ISO/IEC 20000-1, $ROLE" "grcmanager-iso20000-body" oui "$page"
    contains "front/referentiels.php : article 8.6.1, $ROLE" "<code>8.6.1</code>" oui "$page"
    contains "front/referentiels.php : preuves tirees de GLPI, $ROLE" 'id="iso20000-evidence"' oui "$page"
    contains "front/referentiels.php : ligne des incidents, $ROLE" "grc-iso20000-incidents" oui "$page"
    expect "front/referentiels.php : periode de 12 mois, $ROLE" 200 "$(code "$P/referentiels.php?iso20000_period=12")"
    forged=$(body "$P/referentiels.php?iso20000_period=7%27%22%3E")
    contains "front/referentiels.php : periode hors liste ramenee a 3 mois, $ROLE" \
      'value="3" selected' oui "$forged"
    contains "front/referentiels.php : periode hors liste non restituee, $ROLE" "7'\">" non "$forged"
    if [ "$ROLE" = admin ]; then
      contains "front/referentiels.php : lien vers la recherche des tickets, super-admin" "front/ticket.php?reset=reset" oui "$page"
    else
      contains "front/referentiels.php : pas de lien vers la recherche des tickets, lecteur" "front/ticket.php?reset=reset" non "$page"
      contains "front/referentiels.php : lien vers la recherche des changements, lecteur" "front/change.php?reset=reset" oui "$page"
    fi
    ;;
esac
