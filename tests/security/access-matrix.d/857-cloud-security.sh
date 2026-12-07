# shellcheck shell=bash
# Issue #857 : securite du cloud public (rapports Prowler et ScoutSuite importes). Comptes et
# constats de l'entite A seulement ; import, lien avec un fournisseur, suppression et propositions
# refuses en lecture seule ; constat et import de B refuses au gestionnaire de A.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/cloudsecurity.php
if [ "$ROLE" = reader ]; then
  cloud_page=$(body "$P/cloudsecurity.php?status=all")
  contains "cloud : constat de A" "Constat cloud securite A" oui "$cloud_page"
  contains "cloud : rien de B" "Constat cloud securite B" non "$cloud_page"
  contains "cloud : compte de B absent" "222222222222" non "$cloud_page"
  expect "cloud : detail du constat de A" 200 "$(code "$P/cloudsecurity.php?finding=$(id cloudfinding_A)")"
  expect "cloud : detail du constat de B" 404 "$(code "$P/cloudsecurity.php?finding=$(id cloudfinding_B)")"
  expect "front/cloudsecurity.php : importer en lecture seule" 403 \
    "$(code -F import_cloud=1 -F "cloud_file=@$EVIDENCE_PDF;filename=rapport.ocsf.json" -F "_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
  expect "front/cloudsecurity.php : lier un fournisseur en lecture seule" 403 \
    "$(code -d "link_cloud_supplier=1&account=$(id cloudaccount_A)&suppliers_id=0&_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
  expect "front/cloudsecurity.php : supprimer un import en lecture seule" 403 \
    "$(code -d "delete_cloud_import=1&import=$(id cloudimport_A)&_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
  expect "front/cloudsecurity.php : proposer en lecture seule" 403 \
    "$(code -d "propose_cloud=1&finding=$(id cloudfinding_A)&type=nonconformity&_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
fi
if [ "$ROLE" = limited ]; then
  expect "front/cloudsecurity.php : proposer sur un constat de B" 403 \
    "$(code -d "propose_cloud=1&finding=$(id cloudfinding_B)&type=nonconformity&_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
  expect "front/cloudsecurity.php : supprimer un import de B" 403 \
    "$(code -d "delete_cloud_import=1&import=$(id cloudimport_B)&_glpi_csrf_token=$(csrf)" "$P/cloudsecurity.php")"
  expect "front/cloudsecurity.php : proposer sans jeton CSRF" 403 \
    "$(code -d "propose_cloud=1&finding=$(id cloudfinding_A)&type=nonconformity" "$P/cloudsecurity.php")"
fi
