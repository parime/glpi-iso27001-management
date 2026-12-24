# shellcheck shell=bash
# Issue #1818 : statuts du materiel actif (cadre « Materiel actif » de l'onglet Parc de la configuration).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# Lecture : droit de lecture de la rubrique Securite du parc ; modification : droit de modification.
# Les envois laissent la liste vide (valeur par defaut) : rien ne change pour les autres scenarios.
case $ROLE in
  reader)
    page=$(body "$P/config.php?tab=assets")
    contains "configuration, onglet Parc : materiel actif en lecture" 'id="grc-active-fleet"' oui "$page"
    contains "configuration, onglet Parc : materiel actif non modifiable" 'name="save_active_fleet"' non "$page"
    expect "front/config.php : materiel actif en lecture seule" 403 \
      "$(code -d "save_active_fleet=1&active_fleet_include_unset=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  limited|admin)
    page=$(body "$P/config.php?tab=assets")
    contains "configuration, onglet Parc : materiel actif modifiable" 'name="save_active_fleet"' oui "$page"
    expect "front/config.php : materiel actif enregistre" 302 \
      "$(code -d "save_active_fleet=1&active_fleet_include_unset=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : materiel actif sans jeton CSRF" 403 \
      "$(code -d "save_active_fleet=1&active_fleet_states%5B%5D=1" "$P/config.php")"
    # Sans statut regle : aucune mention du filtre sur la page d'accueil de la rubrique.
    contains "front/assetsecurity.php : pas de mention sans filtre" 'data-grc-active-fleet' non \
      "$(body "$P/assetsecurity.php")" ;;
esac
