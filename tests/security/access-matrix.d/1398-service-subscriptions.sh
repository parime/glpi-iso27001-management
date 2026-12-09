# shellcheck shell=bash
# Issue #1398 : abonnements a l'etat des services. Page ouverte a toute personne connectee (aucun
# droit du plugin) : elle ne voit et ne s'abonne qu'aux services affiches de ses entites, et n'ecrit
# que son propre abonnement, y compris avec un profil en lecture seule (preference personnelle,
# comme le signalement d'un risque). S'abonner au service de B hors super-admin : 403.
# Page : front/servicestatus.subscriptions.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
SUB_URL="$P/servicestatus.subscriptions.php"
sub_post() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$SUB_URL"
}
ROW_A="id=\"grc-service-subscription-$(id process_A)\""
ROW_B="id=\"grc-service-subscription-$(id process_B)\""
expect "mes abonnements aux services : page ouverte a toute personne connectee" 200 "$(code "$SUB_URL")"
expect "s'abonner sans jeton CSRF" 403 "$(code -d "subscribe=1&processes_id=$(id process_A)" "$SUB_URL")"
case $ROLE in
  reader|limited)
    page=$(body "$SUB_URL")
    contains "mes abonnements : service de A" "$ROW_A" oui "$page"
    contains "mes abonnements : service de B" "$ROW_B" non "$page"
    expect "s'abonner au service de B" 403 "$(sub_post "subscribe=1&processes_id=$(id process_B)")"
    expect "s'abonner a un service inexistant" 403 "$(sub_post "subscribe=1&processes_id=999999")"
    expect "s'abonner au service de A (abonnement personnel)" 302 "$(sub_post "subscribe=1&processes_id=$(id process_A)")"
    contains "mes abonnements : abonne au service de A" 'name="unsubscribe"' oui "$(body "$SUB_URL")"
    contains "etat des services : bouton d'abonnement" 'servicestatus.subscriptions.php' oui \
      "$(body "$P/servicestatus.php")"
    expect "se desabonner du service de A" 302 "$(sub_post "unsubscribe=1&processes_id=$(id process_A)")"
    contains "mes abonnements : plus abonne au service de A" 'name="unsubscribe"' non "$(body "$SUB_URL")"
    ;;
  admin)
    page=$(body "$SUB_URL")
    contains "mes abonnements : services de A et B (super-admin)" "$ROW_B" oui "$page"
    contains "configuration, Risques et incidents : reglage des abonnements" 'name="subscriptions"' oui \
      "$(body "$P/config.php?tab=risks")"
    contains "preferences : onglet Mes abonnements aux services" "ServiceStatusSubscription" oui \
      "$(body "$BASE/front/preference.php")"
    ;;
esac
