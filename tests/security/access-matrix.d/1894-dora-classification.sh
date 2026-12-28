# shellcheck shell=bash
# Issue #1894 : classement DORA d'un incident. Memes droits que l'incident : front/doraclassification.form.php
# (evaluation, decision) exige de le modifier, front/doraclassification.export.php (contenu des rapports) de le
# lire ; le reglage des seuils exige de modifier le plugin. Fragment charge par tests/security/access-matrix.sh.
dora_tab() { tab PluginGrcmanagerSecurityIncident 'GlpiPlugin%5CGrcmanager%5CDoraClassification$1' "$(id "$1")"; }
contains "onglet Classification DORA de A : motif de A" "Motif DORA securite A" $SEE_INCIDENTS "$(dora_tab incident_A)"
contains "onglet Classification DORA de B : motif de B" "Motif DORA securite B" $SEE_B "$(dora_tab incident_B)"

dora_read=403; [ "$SEE_INCIDENTS" = oui ] && dora_read=200
for report in initial intermediate final threat; do
  expect "front/doraclassification.export.php : $report de A" $dora_read \
    "$(code "$P/doraclassification.export.php?id=$(id incident_A)&report=$report&format=csv")"
done
expect "front/doraclassification.export.php : PDF de A" $dora_read \
  "$(code "$P/doraclassification.export.php?id=$(id incident_A)&report=initial&format=pdf")"
expect "front/doraclassification.export.php : incident de B" $DENY \
  "$(code "$P/doraclassification.export.php?id=$(id incident_B)&report=initial&format=csv")"
# A est classe majeur, jamais decide non majeur : le rapport de reclassement n'existe pas.
dora_reclass=403; [ "$SEE_INCIDENTS" = oui ] && dora_reclass=404
expect "front/doraclassification.export.php : reclassement de A, jamais reclasse" $dora_reclass \
  "$(code "$P/doraclassification.export.php?id=$(id incident_A)&report=reclassification&format=csv")"
expect "front/doraclassification.form.php : sans envoi" 400 "$(code "$P/doraclassification.form.php")"

dora_save() { # incident
  code -d "save_assessment=1&kind=incident&plugin_grcmanager_securityincidents_id=$(id "$1")&rep_media=yes&_glpi_csrf_token=$(csrf)" "$P/doraclassification.form.php"
}
dora_decide() { # incident
  code -d "save_decision=1&kind=incident&plugin_grcmanager_securityincidents_id=$(id "$1")&assessment_id=$(id "dora_classification_${1#incident_}")&decision=not_major&justification=securite&_glpi_csrf_token=$(csrf)" "$P/doraclassification.form.php"
}
case $ROLE in
  none|reader|general)
    expect "front/doraclassification.form.php : evaluation de A" 403 "$(dora_save incident_A)"
    expect "front/doraclassification.form.php : decision de A" 403 "$(dora_decide incident_A)"
    expect "front/doraclassification.form.php : decision de B" 403 "$(dora_decide incident_B)" ;;
  limited)
    expect "front/doraclassification.form.php : evaluation de A" 302 "$(dora_save incident_A)"
    expect "front/doraclassification.form.php : evaluation de B" 403 "$(dora_save incident_B)"
    expect "front/doraclassification.form.php : decision de B" 403 "$(dora_decide incident_B)" ;;
  admin)
    expect "front/doraclassification.form.php : evaluation de A" 302 "$(dora_save incident_A)" ;;
esac
case $ROLE in none|reader)
  expect "front/config.php : seuils internes DORA sans le droit de modifier" 403 \
    "$(code -d "update_dora_classification=1&cost_eur=5&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
