# shellcheck shell=bash
# Issue #862 : etat des services (Assistance > Crise et continuite, onglet Etat des services). Droit
# de la continuite et entite du service : page refusee sans ce droit, lecture seule pour le lecteur
# (aucun changement d'etat), changement par le gestionnaire de A sur un service de A seulement ; le
# service de B n'est ni nomme ni modifie hors super-admin.
# Page : front/servicestatus.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/servicestatus.php
ss_post() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/servicestatus.php"
}
# Changement sans effet (meme etat, meme message) : le jeu de donnees reste le meme.
SS_A="update_status=1&processes_id=$(id process_A)&status=outage&message=Panne+securite+A"
SS_B="update_status=1&processes_id=$(id process_B)&status=maintenance&message=Maintenance+securite+B"
case $ROLE in
  none|general)
    expect "etat des services : sans le droit de la continuite" 403 "$(code "$P/servicestatus.php")"
    expect "changer l'etat d'un service de A : sans le droit de la continuite" 403 "$(ss_post "$SS_A")"
    ;;
  reader|limited)
    page=$(body "$P/servicestatus.php")
    contains "etat des services : service de A" "Panne securite A" oui "$page"
    contains "etat des services : service de B" "Maintenance securite B" non "$page"
    expect "changer l'etat d'un service de B" 403 "$(ss_post "$SS_B")"
    expect "repasser en operationnel un service de B" 403       "$(ss_post "back_to_operational=1&processes_id=$(id process_B)")"
    if [ "$ROLE" = reader ]; then
      contains "etat des services en lecture seule : pas de formulaire" 'name="update_status"' non "$page"
      expect "changer l'etat d'un service de A en lecture seule" 403 "$(ss_post "$SS_A")"
    else
      contains "etat des services : formulaire du gestionnaire de A" 'name="update_status"' oui "$page"
      expect "changer l'etat d'un service de A (gestionnaire de A)" 302 "$(ss_post "$SS_A")"
    fi
    ;;
  admin)
    page=$(body "$P/servicestatus.php")
    contains "etat des services : service de B (super-admin)" "Maintenance securite B" oui "$page"
    contains "front/crisiscontinuity.php : carte vers l'etat des services" "front/servicestatus.php" oui       "$(body "$P/crisiscontinuity.php")"
    contains "configuration, Risques et incidents : reglages de l'etat des services"       'id="grc-service-status-settings"' oui "$(body "$P/config.php?tab=risks")"
    expect "changer l'etat d'un service sans jeton CSRF" 403       "$(code -d "$SS_A" "$P/servicestatus.php")"
    expect "changer l'etat d'un service inexistant" 403 "$(ss_post "update_status=1&processes_id=999999&status=outage")"
    expect "changer l'etat d'un service de A (super-admin)" 302 "$(ss_post "$SS_A")"
    ;;
esac
