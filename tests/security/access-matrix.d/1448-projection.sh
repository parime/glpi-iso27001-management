# shellcheck shell=bash
# Issue #1448 (lot 2) : copie de la projection d'une evaluation dans un referentiel personnalise,
# refusee sans droit de modifier les referentiels personnalises.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ] || [ "$ROLE" = none ]; then
  expect "front/frameworkmapping.php : copier une projection sans droit de modification" 403 \
    "$(code -d "copy_projection=1&projection_source=iso27001&projection_target=custom_1&codes[]=X&_glpi_csrf_token=$(csrf)" "$P/frameworkmapping.php")"
fi
