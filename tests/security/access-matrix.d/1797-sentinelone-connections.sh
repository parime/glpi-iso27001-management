# shellcheck shell=bash
# Issue #1797 : connexions SentinelOne (une par site) dans l'onglet Connecteurs de la configuration.
# Ajouter, modifier, tester ou supprimer une connexion exige le droit de modifier la configuration
# du plugin et le jeton CSRF ; la cle d'API n'est jamais renvoyee a la page.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
s1_post() { # action, identifiant de la connexion : code HTTP
  code -d "$1=1&sentinelone_connection_id=$2&sentinelone_name=x&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|reader)
    for action in update_sentinelone_connection test_sentinelone_connection delete_sentinelone_connection; do
      expect "front/config.php : $action sans droit de modifier la configuration" 403 \
        "$(s1_post "$action" "$(id s1_connection_B)")"
    done
    ;;
  admin)
    page=$(body "$P/config.php?tab=connectors")
    contains "configuration, Connecteurs : connexion SentinelOne du site B" "id=\"grc-s1-connection-$(id s1_connection_B)\"" oui "$page"
    contains "configuration, Connecteurs : ajout d'une connexion SentinelOne" 'id="grc-s1-add"' oui "$page"
    contains "configuration, Connecteurs : cle d'API jamais renvoyee" 'cle-fictive-1797' non "$page"
    expect "front/config.php : suppression d'une connexion SentinelOne sans jeton CSRF" 403 \
      "$(code -d "delete_sentinelone_connection=1&sentinelone_connection_id=$(id s1_connection_B)" "$P/config.php")"
    contains "front/parkvulnerability.php : filtre par site SentinelOne" 'name="s1_site"' oui \
      "$(body "$P/parkvulnerability.php")"
    ;;
esac
