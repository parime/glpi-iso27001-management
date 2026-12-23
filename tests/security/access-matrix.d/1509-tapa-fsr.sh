# shellcheck shell=bash
# Issue #1509 : onglet « TAPA FSR » de l'evaluation de securite physique et son enregistrement
# (front/physicalsecurityassessment.form.php, save_tapa). Reserve a la norme TAPA active.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).

TAPA_FORM="$P/physicalsecurityassessment.form.php"
TAPA_TAB='GlpiPlugin%5CGrcmanager%5CPhysicalSecurityAssessment$3'

case $ROLE in
  admin)
    tapa_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    contains "tapa : pas d'onglet sans la norme TAPA" "grc-physical-tapa" non \
      "$(tab GlpiPlugin%5CGrcmanager%5CPhysicalSecurityAssessment "$TAPA_TAB" "$(id physical_A)")"
    expect "tapa : enregistrement refuse sans la norme TAPA" 403 \
      "$(code -d "plugin_grcmanager_physicalsecurityassessments_id=$(id physical_A)&save_tapa=1&level=C&_glpi_csrf_token=$(csrf)" "$TAPA_FORM")"

    expect "tapa : normes actives SMSI, TAPA et RGPD" 302 "$(tapa_standards iso27001 tapa gdpr)"
    expect "tapa : enregistrement sans jeton refuse" 403 \
      "$(code -d "plugin_grcmanager_physicalsecurityassessments_id=$(id physical_A)&save_tapa=1&level=C" "$TAPA_FORM")"
    expect "tapa : enregistrement, super-admin" 302 \
      "$(code -d "plugin_grcmanager_physicalsecurityassessments_id=$(id physical_A)&save_tapa=1&level=B&scheme=single_site&certificate_number=CERT-MATRICE-A&_glpi_csrf_token=$(csrf)" "$TAPA_FORM")"
    contains "tapa : onglet, super-admin" "CERT-MATRICE-A" oui \
      "$(tab GlpiPlugin%5CGrcmanager%5CPhysicalSecurityAssessment "$TAPA_TAB" "$(id physical_A)")"
    expect "tapa : evaluation inexistante refusee" 400 \
      "$(code -d "plugin_grcmanager_physicalsecurityassessments_id=999999&save_tapa=1&level=C&_glpi_csrf_token=$(csrf)" "$TAPA_FORM")"

    expect "tapa : normes actives SMSI et RGPD remises" 302 "$(tapa_standards iso27001 gdpr)"
    ;;
esac
