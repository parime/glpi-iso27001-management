# shellcheck shell=bash
# Issue #1881 : rubrique « Anticorruption » : exigences d'ISO 37001 (front/iso37001requirement.php,
# front/iso37001requirement.form.php) et mesures de la loi Sapin II (front/sapin2measure.php,
# front/sapin2measure.form.php).
# - normes inactives (jeu de donnees) : pages et envois refuses a tous, super-admin compris ;
# - loi Sapin II seule activee : sa page s'ouvre, celle d'ISO 37001 reste refusee ;
# - puis les deux, avec les comptes du fragment setup.d/1881-anticorruption.php : iso-anticorruption
#   (entite A) voit l'evaluation de A et pas celle de B, n'ecrit pas dans B, ne cree pas de questionnaire
#   sans le droit des fournisseurs et ne voit ni registre ferme ni alertes ; iso-anticorruption-lecture
#   n'enregistre rien ; iso-anticorruption-sans-norme est refuse.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

BRIBERY_ISO="$BASE/plugins/grcmanager/front/iso37001requirement"
BRIBERY_LAW="$BASE/plugins/grcmanager/front/sapin2measure"

bribery_standards_1881() {
  local data s
  data="update_active_standards=1&_glpi_csrf_token=$(csrf)"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  code -d "$data" "$P/config.php"
}

bribery_save_1881() { # <page> <entite> <exigence> <texte>
  code -d "entities_id=$2&code=$3&status=compliant&comment=$4&save=1&_glpi_csrf_token=$(csrf)" "$1.form.php"
}

bribery_refused_1881() {
  expect "anticorruption, $1 : page ISO 37001 refusee" 403 "$(code "$BRIBERY_ISO.php")"
  expect "anticorruption, $1 : page Sapin II refusee" 403 "$(code "$BRIBERY_LAW.php")"
  expect "anticorruption, $1 : enregistrement ISO 37001 refuse" 403 "$(bribery_save_1881 "$BRIBERY_ISO" 0 8.2 X)"
  expect "anticorruption, $1 : enregistrement Sapin II refuse" 403 "$(bribery_save_1881 "$BRIBERY_LAW" 0 17.3 X)"
}

case $ROLE in
  none|reader|limited|general)
    bribery_refused_1881 "$ROLE (normes inactives)"
    ;;
  admin)
    bribery_refused_1881 "super-admin (normes inactives)"

    expect "anticorruption : loi Sapin II seule activee" 302 "$(bribery_standards_1881 iso27001 sapin2 gdpr)"
    expect "anticorruption : page Sapin II" 200 "$(code "$BRIBERY_LAW.php")"
    expect "anticorruption : page ISO 37001 toujours refusee" 403 "$(code "$BRIBERY_ISO.php")"
    contains "anticorruption : criteres de la loi" "grc-sapin2-scope" oui "$(body "$BRIBERY_LAW.php")"
    expect "anticorruption : les deux activees" 302 "$(bribery_standards_1881 iso27001 iso37001 sapin2 gdpr)"
    expect "anticorruption : page ISO 37001" 200 "$(code "$BRIBERY_ISO.php")"
    contains "anticorruption : formulaire d'une mesure" 'id="grc-requirement-form"' oui \
      "$(body "$BRIBERY_LAW.php?code=17.2")"
    contains "anticorruption : numero inconnu sans formulaire" 'id="grc-requirement-form"' non \
      "$(body "$BRIBERY_LAW.php?code=17.9")"
    expect "anticorruption : ouverture directe de l'envoi ISO 37001" 400 "$(code "$BRIBERY_ISO.form.php")"
    expect "anticorruption : ouverture directe de l'envoi Sapin II" 400 "$(code "$BRIBERY_LAW.form.php")"
    expect "anticorruption : envoi sans jeton refuse" 403 \
      "$(code -d "entities_id=0&code=17.3&status=compliant&save=1" "$BRIBERY_LAW.form.php")"
    bribery_admin_jar=$JAR
    JAR=$(mktemp)

    expect "anticorruption, profil dedie : connexion" 0 "$(section_only_login iso-anticorruption; echo $?)"
    page=$(body "$BRIBERY_LAW.php")
    contains "anticorruption, profil dedie : evaluation de A" "Evaluation corruption A" oui "$page"
    contains "anticorruption, profil dedie : pas celle de B" "Evaluation corruption B" non "$page"
    contains "anticorruption, profil dedie : registre des alertes absent" "whistleblowreport" non "$page"
    contains "anticorruption, profil dedie : registres fermes absents" "grc-antibribery-resources" non "$page"
    expect "anticorruption, profil dedie : envoi pour B" 302 \
      "$(bribery_save_1881 "$BRIBERY_LAW" "$(id entity_1881_B)" 17.3 Forge1881)"
    contains "anticorruption, profil dedie : rien d'ecrit" "Forge1881" non "$(body "$BRIBERY_LAW.php")"
    expect "anticorruption, profil dedie : questionnaire sans droit" 302 \
      "$(code -d "create_questionnaire=1&_glpi_csrf_token=$(csrf)" "$BRIBERY_LAW.form.php")"

    expect "anticorruption, lecture : connexion" 0 "$(section_only_login iso-anticorruption-lecture; echo $?)"
    expect "anticorruption, lecture : page" 200 "$(code "$BRIBERY_ISO.php")"
    contains "anticorruption, lecture : pas de formulaire" 'id="grc-requirement-form"' non \
      "$(body "$BRIBERY_LAW.php?code=17.3")"
    expect "anticorruption, lecture : enregistrement refuse" 403 \
      "$(bribery_save_1881 "$BRIBERY_LAW" "$(id entity_1881_A)" 17.3 X)"

    expect "anticorruption, sans norme : connexion" 0 "$(section_only_login iso-anticorruption-sans-norme; echo $?)"
    bribery_refused_1881 "sans norme"

    rm -f "$JAR"
    JAR=$bribery_admin_jar
    contains "anticorruption : aucun questionnaire cree sans droit" 'name="create_questionnaire"' oui \
      "$(body "$BRIBERY_LAW.php")"
    expect "anticorruption : normes actives SMSI et RGPD remises" 302 "$(bribery_standards_1881 iso27001 gdpr)"
    ;;
esac
