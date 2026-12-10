# shellcheck shell=bash
# Issue #1442 : connecteur Dependency-Track en lecture seule. Voir les projets rattaches, constats
# et regles : lecture du plugin ET application visible (entite), dans l'onglet SBOM et VEX et dans
# Vulnerabilites du parc. Rattacher, lire maintenant, ticket : modification du plugin en plus, par
# front/dependencytrack.form.php (POST seulement, jeton CSRF). Reglages : onglet Connecteurs.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
dt_tab() {
  tab Appliance 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id "appliance_$1")"
}
dt_post() { # donnees
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/dependencytrack.form.php"
}
case $ROLE in
  none|general) DT_TAB=non; DT_A=403; DT_B=403 ;;
  reader)       DT_TAB=oui; DT_A=403; DT_B=403 ;;
  limited)      DT_TAB=oui; DT_A=302; DT_B=404 ;;
  *)            DT_TAB=oui; DT_A=302; DT_B=302 ;;
esac
contains "onglet SBOM et VEX : constat Dependency-Track de A" "Composant Dependency-Track A" $DT_TAB "$(dt_tab A)"
contains "onglet SBOM et VEX : constat Dependency-Track de B" "Composant Dependency-Track B" $SEE_B "$(dt_tab B)"
# Rattachement idempotent (projet deja rattache a la meme application) : le jeu de donnees ne change pas.
expect "front/dependencytrack.form.php : rattacher le projet de A" $DT_A \
  "$(dt_post "link_project=1&project_id=$(id dtrack_project_A)&appliances_id=$(id appliance_A)")"
expect "front/dependencytrack.form.php : rattacher le projet de B" $DT_B \
  "$(dt_post "link_project=1&project_id=$(id dtrack_project_B)&appliances_id=$(id appliance_B)")"
case $ROLE in
  none)
    expect "front/dependencytrack.form.php : lecture sans droit" 403 "$(dt_post "read_now=1")"
    ;;
  reader)
    expect "front/dependencytrack.form.php : lecture en lecture seule" 403 "$(dt_post "read_now=1")"
    expect "front/dependencytrack.form.php : ticket en lecture seule" 403 \
      "$(dt_post "create_ticket=1&finding_id=$(id dtrack_finding_A)")"
    expect "front/config.php : reglage Dependency-Track en lecture seule" 403 \
      "$(code -d "save_dtrack=1&dtrack_url=https://dtrack.example.test&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  limited)
    expect "front/dependencytrack.form.php : rattacher sans jeton CSRF" 403 \
      "$(code -d "link_project=1&project_id=$(id dtrack_project_A)&appliances_id=$(id appliance_A)" "$P/dependencytrack.form.php")"
    contains "front/parkvulnerability.php : constat Dependency-Track de B absent" 'Composant Dependency-Track B' non \
      "$(body "$P/parkvulnerability.php")"
    ;;
  admin)
    expect "front/dependencytrack.form.php : ouverte sans formulaire" 400 "$(code "$P/dependencytrack.form.php")"
    contains "front/parkvulnerability.php : constat Dependency-Track de A" 'Composant Dependency-Track A' oui \
      "$(body "$P/parkvulnerability.php")"
    contains "front/config.php?tab=connectors : reglage Dependency-Track" 'name="dtrack_url"' oui \
      "$(body "$P/config.php?tab=connectors")"
    ;;
esac
