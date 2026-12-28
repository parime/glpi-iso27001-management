# shellcheck shell=bash
# Issue #1902 : reference energetique normalisee, onglet d'un indicateur (front/energynormalisation.form.php
# pour les envois). Jeu : setup.d/1812-energie.php et setup.d/1902-reference-energie.php.
# - ISO 50001 inactive : page et envois refuses a tous ;
# - norme activee par le super-admin : page sans envoi redirigee vers la liste, envoi sans jeton refuse ;
#   iso-energie (entite A) lit et modifie A, ne lit ni ne modifie B ; sans la norme ou la rubrique : refus.
# Fragment charge par tests/security/access-matrix.sh ; energy_standards_1812 et section_only_login
# viennent du fragment 1812-energie.sh, charge avant celui-ci.
EB_FORM="$BASE/plugins/grcmanager/front/energynormalisation.form.php"
EB_TYPE='GlpiPlugin%5CGrcmanager%5CEnergyIndicator'
EB_TAB='GlpiPlugin%5CGrcmanager%5CEnergyNormalisation%241'

eb_post() { # <A|B> <champs> : code de la reponse
  code -d "energyindicators_id=$(id "energy_indicator_$1")&$2&_glpi_csrf_token=$(csrf)" "$EB_FORM"
}

eb_refused() { # <libelle>
  expect "reference energie, $1 : page refusee" 403 "$(code "$EB_FORM")"
  expect "reference energie, $1 : envoi refuse" 403 "$(eb_post A 'add_variable=1&name=Refusee')"
  contains "reference energie, $1 : onglet vide" "grc-energy-normalisation" non \
    "$(tab "$EB_TYPE" "$EB_TAB" "$(id energy_indicator_A)")"
}

case $ROLE in
  none|reader|limited|general)
    eb_refused "$ROLE (ISO 50001 inactive)"
    ;;
  admin)
    eb_refused "super-admin (ISO 50001 inactive)"
    expect "reference energie : normes actives" 302 "$(energy_standards_1812 iso27001 iso50001 gdpr)"
    expect "reference energie : page sans envoi, vers la liste" 302 "$(code "$EB_FORM")"
    expect "reference energie : envoi sans jeton refuse" 403 \
      "$(code -d "energyindicators_id=$(id energy_indicator_A)&add_variable=1&name=X" "$EB_FORM")"
    contains "reference energie : onglet de B, super-admin" "Degres-jours B" oui \
      "$(tab "$EB_TYPE" "$EB_TAB" "$(id energy_indicator_B)")"
    contains "reference energie : reglage affiche" "grc-energy-baseline-config" oui \
      "$(body "$BASE/plugins/grcmanager/front/config.php?tab=controls")"

    eb_admin_jar=$JAR
    JAR=$(mktemp)
    expect "reference energie, profil energie : connexion" 0 "$(section_only_login iso-energie; echo $?)"
    contains "reference energie, profil energie : onglet de A" "Degres-jours A" oui \
      "$(tab "$EB_TYPE" "$EB_TAB" "$(id energy_indicator_A)")"
    contains "reference energie, profil energie : onglet de B vide" "Degres-jours B" non \
      "$(tab "$EB_TYPE" "$EB_TAB" "$(id energy_indicator_B)")"
    expect "reference energie, profil energie : valeur de A" 302 \
      "$(eb_post A "save_month=1&month=2026-01&values%5B$(id energy_variable_A)%5D=350")"
    for fields in 'add_variable=1&name=Intrus' "delete_variable=$(id energy_variable_B)" \
      "save_month=1&month=2026-01&values%5B$(id energy_variable_B)%5D=1" 'delete_month=2026-01' \
      'import_values=1' 'validate_baseline=1' 'report_change=1&change_date=2026-01-01&change_comment=X'; do
      expect "reference energie, profil energie : ${fields%%=*} sur B refuse" 403 "$(eb_post B "$fields")"
    done

    expect "reference energie, sans norme : connexion" 0 "$(section_only_login iso-energie-sans-norme; echo $?)"
    eb_refused "sans norme"
    expect "reference energie, sans rubrique : connexion" 0 \
      "$(section_only_login iso-energie-sans-rubrique; echo $?)"
    eb_refused "sans rubrique"

    rm -f "$JAR"
    JAR=$eb_admin_jar
    expect "reference energie : normes remises" 302 "$(energy_standards_1812 iso27001 gdpr)"
    ;;
esac
