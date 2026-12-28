# shellcheck shell=bash
# Issue #1880 : exigences d'ISO 37301 evaluees par entite (rubrique « Conformite (ISO 37301) »).
# - norme inactive (jeu de donnees) : front/iso37301requirement.php et front/iso37301requirement.form.php
#   refusees a tous, super-admin compris ;
# - norme activee par le super-admin : page ouverte, envoi sans jeton refuse ; puis trois comptes du
#   fragment setup.d/1880-iso-37301.php : iso-conformite (entite A) voit l'evaluation de A et pas celle
#   de B, n'ecrit pas dans B et ne voit ni le nom ni l'adresse du registre des alertes ;
#   iso-conformite-lecture ne peut rien enregistrer ; iso-conformite-sans-norme est refuse.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

COMPLIANCE_PAGE="$BASE/plugins/grcmanager/front/iso37301requirement.php"
COMPLIANCE_FORM="$BASE/plugins/grcmanager/front/iso37301requirement.form.php"

compliance_standards_1880() {
  local data s
  data="update_active_standards=1&_glpi_csrf_token=$(csrf)"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  code -d "$data" "$P/config.php"
}

compliance_save_1880() { # <entite> <texte> : evaluation de 4.5
  code -d "entities_id=$1&code=4.5&status=compliant&comment=$2&save=1&_glpi_csrf_token=$(csrf)" "$COMPLIANCE_FORM"
}

compliance_refused_1880() {
  expect "conformite, $1 : page refusee" 403 "$(code "$COMPLIANCE_PAGE")"
  expect "conformite, $1 : enregistrement refuse" 403 "$(compliance_save_1880 0 X)"
}

case $ROLE in
  none|reader|limited|general)
    compliance_refused_1880 "$ROLE (ISO 37301 inactive)"
    ;;
  admin)
    compliance_refused_1880 "super-admin (ISO 37301 inactive)"

    expect "conformite : norme ISO 37301 activee" 302 "$(compliance_standards_1880 iso27001 iso37301 gdpr)"
    expect "conformite : page, super-admin" 200 "$(code "$COMPLIANCE_PAGE")"
    contains "conformite : formulaire d'une exigence" "grc-requirement-form" oui "$(body "$COMPLIANCE_PAGE?code=8.3")"
    contains "conformite : exigence inconnue sans formulaire" 'id="grc-requirement-form"' non \
      "$(body "$COMPLIANCE_PAGE?code=9.9")"
    expect "conformite : ouverture directe de l'envoi" 400 "$(code "$COMPLIANCE_FORM")"
    expect "conformite : envoi sans jeton refuse" 403 \
      "$(code -d "entities_id=0&code=4.5&status=compliant&save=1" "$COMPLIANCE_FORM")"
    compliance_admin_jar=$JAR
    JAR=$(mktemp)

    expect "conformite, profil conformite : connexion" 0 "$(section_only_login iso-conformite; echo $?)"
    page=$(body "$COMPLIANCE_PAGE")
    contains "conformite, profil conformite : evaluation de A" "Evaluation conformite A" oui "$page"
    contains "conformite, profil conformite : pas celle de B" "Evaluation conformite B" non "$page"
    contains "conformite, profil conformite : registre des alertes absent" "whistleblowreport" non "$page"
    contains "conformite, profil conformite : obligations absentes" "grc-compliance-obligations" non "$page"
    expect "conformite, profil conformite : envoi pour B" 302 "$(compliance_save_1880 "$(id entity_1880_B)" Forge1880)"
    contains "conformite, profil conformite : rien d'ecrit" "Forge1880" non "$(body "$COMPLIANCE_PAGE")"

    expect "conformite, lecture : connexion" 0 "$(section_only_login iso-conformite-lecture; echo $?)"
    expect "conformite, lecture : page" 200 "$(code "$COMPLIANCE_PAGE")"
    contains "conformite, lecture : pas de formulaire" 'id="grc-requirement-form"' non \
      "$(body "$COMPLIANCE_PAGE?code=4.5")"
    expect "conformite, lecture : enregistrement refuse" 403 "$(compliance_save_1880 "$(id entity_1880_A)" X)"

    expect "conformite, sans norme : connexion" 0 "$(section_only_login iso-conformite-sans-norme; echo $?)"
    compliance_refused_1880 "sans norme"

    rm -f "$JAR"
    JAR=$compliance_admin_jar
    expect "conformite : normes actives SMSI et RGPD remises" 302 "$(compliance_standards_1880 iso27001 gdpr)"
    ;;
esac
