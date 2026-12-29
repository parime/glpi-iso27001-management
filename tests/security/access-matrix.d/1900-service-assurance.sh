# shellcheck shell=bash
# Issue #1900 : onglet « Disponibilite et capacite » d'une application et ses actions
# (front/serviceassurance.form.php). Il faut le droit de la rubrique Reglementations ET l'application
# visible (droit natif et entite) ; « general » n'a pas le droit de lire les applications.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
SAF="$P/serviceassurance.form.php"
SAT='GlpiPlugin%5CGrcmanager%5CServiceAssurance$1'
case $ROLE in
  none)    SA_TAB=non; SA_A=403; SA_B=403 ;;
  reader)  SA_TAB=oui; SA_A=403; SA_B=404 ;;
  general) SA_TAB=non; SA_A=404; SA_B=404 ;;
  limited) SA_TAB=oui; SA_A=302; SA_B=404 ;;
  *)       SA_TAB=oui; SA_A=302; SA_B=302 ;;
esac
contains "onglet disponibilite de l'application de A" "Mesure disponibilite service A" $SA_TAB \
  "$(tab Appliance "$SAT" "$(id appliance_A)")"
contains "onglet disponibilite de l'application de B" "Mesure disponibilite service B" "$SEE_B" \
  "$(tab Appliance "$SAT" "$(id appliance_B)")"
for sa_side in A B; do
  if [ "$sa_side" = A ]; then SA_CODE=$SA_A; else SA_CODE=$SA_B; fi
  expect "disponibilite du service de $sa_side : objectif" "$SA_CODE" \
    "$(code -d "save_service=1&appliances_id=$(id "appliance_$sa_side")&target=99.5&comment=Mesure disponibilite service $sa_side&_glpi_csrf_token=$(csrf)" "$SAF")"
  expect "disponibilite du service de $sa_side : arret" "$SA_CODE" \
    "$(code -d "save_outage=1&id=$(id "outage_1900_$sa_side")&appliances_id=$(id "appliance_$sa_side")&date_begin=2026-01-05T08:00&date_end=2026-01-05T09:00&comment=Arret securite service $sa_side&_glpi_csrf_token=$(csrf)" "$SAF")"
done
expect "disponibilite du service sans jeton CSRF" 403 \
  "$(code -d "save_service=1&appliances_id=$(id appliance_A)&target=99.5" "$SAF")"
if [ "$ROLE" = reader ] || [ "$ROLE" = none ]; then
  expect "disponibilite du service de A : supprimer un arret" 403 \
    "$(code -d "delete_outage=1&id=$(id outage_1900_A)&appliances_id=$(id appliance_A)&_glpi_csrf_token=$(csrf)" "$SAF")"
fi
if [ "$ROLE" = limited ]; then
  # Arret d'un autre service vise depuis le sien : la ligne n'est pas modifiee (l'administrateur la voit ensuite).
  code -d "delete_outage=1&id=$(id outage_1900_B)&appliances_id=$(id appliance_A)&_glpi_csrf_token=$(csrf)" "$SAF" > /dev/null
fi
if [ "$ROLE" = admin ]; then
  contains "arret du service de B intact" "Arret securite service B" oui "$(tab Appliance "$SAT" "$(id appliance_B)")"
fi
