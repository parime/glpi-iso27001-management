# shellcheck shell=bash
# Issue #1448 : tables de correspondance entre référentiels (configuration, onglet Référentiels) :
# import et suppression refusés sans le droit de création ou de suppression de la rubrique
# « Réglementations » ; page de consultation (front/frameworkmapping.php) refusée sans droit de lecture.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ] || [ "$ROLE" = none ]; then
  expect "front/config.php : analyser une table de correspondance sans droit de creation" 403 \
    "$(code -d "analyse_framework_mapping=1&name=securite&source_framework=nis2&target_framework=nist_csf&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "front/config.php : confirmer une table de correspondance sans droit de creation" 403 \
    "$(code -d "confirm_framework_mapping=1&import_token=0&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "front/config.php : supprimer une table de correspondance sans droit de suppression" 403 \
    "$(code -d "delete_framework_mapping=1&mapping_id=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
if [ "$ROLE" = none ]; then
  expect "front/frameworkmapping.php sans droit de lecture" 403 "$(code "$P/frameworkmapping.php")"
fi
