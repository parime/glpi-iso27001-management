# shellcheck shell=bash
# Issue #1508 (lot 1) : dangers et risques professionnels (ISO 45001, 6.1.2), pages
# front/occupationalrisk.php (liste et indicateurs) et front/occupationalrisk.form.php (fiche).
# - ISO 45001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 45001 : liste, liste filtree, fiche ; puis trois profils ouvrent leur
#   session (comptes du fragment setup.d/1508-risques-professionnels.php) :
#   iso-sst (rubrique Sante et securite + ISO 45001, entite A) : liste de A seulement, fiche de A, pas
#   celle de B ; iso-sst-sans-norme et iso-sst-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

OCR_LIST="$BASE/plugins/grcmanager/front/occupationalrisk.php"
OCR_FORM="$BASE/plugins/grcmanager/front/occupationalrisk.form.php"
OCR_HIGH="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=high"

case $ROLE in
  none|reader|limited|general)
    expect "risques professionnels : liste refusee (ISO 45001 inactive)" 403 "$(code "$OCR_LIST")"
    expect "risques professionnels : fiche refusee (ISO 45001 inactive)" 403 \
      "$(code "$OCR_FORM?id=$(id occupational_risk_A)")"
    ;;
  admin)
    ocr_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "risques professionnels : liste refusee au super-admin (ISO 45001 inactive)" 403 "$(code "$OCR_LIST")"

    expect "risques professionnels : normes actives SMSI, ISO 45001 et RGPD" 302 \
      "$(ocr_standards iso27001 iso45001 gdpr)"
    expect "risques professionnels : liste, super-admin" 200 "$(code "$OCR_LIST")"
    expect "risques professionnels : liste filtree, super-admin" 200 "$(code "$OCR_LIST?$OCR_HIGH")"
    contains "risques professionnels : indicateurs, super-admin" "grc-occupational-risks" oui "$(body "$OCR_LIST")"
    expect "risques professionnels : nouvelle fiche, super-admin" 200 "$(code "$OCR_FORM")"
    expect "risques professionnels : fiche de A, super-admin" 200 "$(code "$OCR_FORM?id=$(id occupational_risk_A)")"
    expect "risques professionnels : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&work_unit=Y&add=1" "$OCR_FORM")"
    ocr_admin_jar=$JAR
    JAR=$(mktemp)

    expect "risques professionnels, profil sst : connexion" 0 "$(section_only_login iso-sst; echo $?)"
    list=$(body "$OCR_LIST")
    expect "risques professionnels, profil sst : liste" 200 "$(code "$OCR_LIST")"
    contains "risques professionnels, profil sst : risque de A" "Risque professionnel A" oui "$list"
    contains "risques professionnels, profil sst : pas de risque de B" "Risque professionnel B" non "$list"
    expect "risques professionnels, profil sst : fiche de A" 200 "$(code "$OCR_FORM?id=$(id occupational_risk_A)")"
    expect "risques professionnels, profil sst : fiche de B refusee" 403 \
      "$(code "$OCR_FORM?id=$(id occupational_risk_B)")"
    expect "risques professionnels, profil sst : modification de B refusee" 403 \
      "$(code -d "id=$(id occupational_risk_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$OCR_FORM")"
    expect "risques professionnels, profil sst : suppression de B refusee" 403 \
      "$(code -d "id=$(id occupational_risk_B)&purge=1&_glpi_csrf_token=$(csrf)" "$OCR_FORM")"

    expect "risques professionnels, sans norme : connexion" 0 \
      "$(section_only_login iso-sst-sans-norme; echo $?)"
    expect "risques professionnels, sans norme : liste refusee" 403 "$(code "$OCR_LIST")"
    expect "risques professionnels, sans norme : fiche refusee" 403 \
      "$(code "$OCR_FORM?id=$(id occupational_risk_A)")"

    expect "risques professionnels, sans rubrique : connexion" 0 \
      "$(section_only_login iso-sst-sans-rubrique; echo $?)"
    expect "risques professionnels, sans rubrique : liste refusee" 403 "$(code "$OCR_LIST")"
    expect "risques professionnels, sans rubrique : fiche refusee" 403 \
      "$(code "$OCR_FORM?id=$(id occupational_risk_A)")"

    rm -f "$JAR"
    JAR=$ocr_admin_jar
    expect "risques professionnels : normes actives SMSI et RGPD remises" 302 "$(ocr_standards iso27001 gdpr)"
    ;;
esac
