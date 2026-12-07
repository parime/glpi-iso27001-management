# shellcheck shell=bash
# Issue #856 : surface d'attaque externe passive, noms et services de l'entite A seulement ; recherche,
# import et revue refuses en lecture seule ; revue du gestionnaire avec jeton CSRF ; domaines surveilles
# et interrupteur de l'onglet Connecteurs reserves a qui modifie la configuration (connexions sortantes).
# Aucune requete vers un service exterieur : les domaines du jeu de donnees ne sont pas actives.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/attacksurface.php
SURFACE_CONFIG=403
[ "$ROLE" = admin ] && SURFACE_CONFIG=302
# Valeurs par defaut (desactivee, 5 domaines) : l'etat ne change pas.
expect "configuration, Connecteurs : regler la surface d'attaque externe" $SURFACE_CONFIG \
  "$(code -d "save_attack_surface=1&attack_surface_enabled=0&attack_surface_budget=5&_glpi_csrf_token=$(csrf)" "$P/config.php")"
if [ "$ROLE" = reader ]; then
  page=$(body "$P/attacksurface.php")
  contains "surface d'attaque : nom de A" "oublie.surface-a.example" oui "$page"
  contains "surface d'attaque : nom de B absent" "oublie.surface-b.example" non "$page"
  contains "surface d'attaque : service de A" "192.0.2.50" oui "$page"
  contains "surface d'attaque : service de B absent" "198.51.100.50" non "$page"
  expect "front/attacksurface.php : rechercher en lecture seule" 403 \
    "$(code -d "search_domain=1&id=1&_glpi_csrf_token=$(csrf)" "$P/attacksurface.php")"
  expect "front/attacksurface.php : importer en lecture seule" 403 \
    "$(code -d "import_export=1&source=shodan&_glpi_csrf_token=$(csrf)" "$P/attacksurface.php")"
  expect "front/attacksurface.php : marquer comme revu en lecture seule" 403 \
    "$(code -d "review_host=1&id=$(id attack_surface_host_a)&_glpi_csrf_token=$(csrf)" "$P/attacksurface.php")"
  expect "front/attacksurface.php : retirer un import en lecture seule" 403 \
    "$(code -d "clear_import=1&source=shodan&_glpi_csrf_token=$(csrf)" "$P/attacksurface.php")"
fi
if [ "$ROLE" = limited ]; then
  # Retirer la marque d'un nom qui n'en a pas : l'etat ne change pas.
  expect "front/attacksurface.php : revue d'un nom de A" 302 \
    "$(code -d "unreview_host=1&id=$(id attack_surface_host_a)&_glpi_csrf_token=$(csrf)" "$P/attacksurface.php")"
  expect "front/attacksurface.php : revue sans jeton CSRF" 403 \
    "$(code -d "unreview_host=1&id=$(id attack_surface_host_a)" "$P/attacksurface.php")"
fi
