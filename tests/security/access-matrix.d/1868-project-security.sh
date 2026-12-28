# shellcheck shell=bash
# Issue #1868 : onglet « Securite » d'un projet GLPI et ses actions (front/projectsecurity.form.php).
# Il faut le droit du plugin ET le projet visible (droit natif et entite). Le visa est reserve au groupe
# RSSI : aucun profil n'en est membre ici, meme le super-administrateur ne peut pas viser.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
PSF="$P/projectsecurity.form.php"
PST='GlpiPlugin%5CGrcmanager%5CProjectSecurity$1'
ps_answers="answers[data_classification]=low&answers[personal_data]=no&answers[new_supplier]=no&answers[online_service]=no&answers[internet_exposed]=no&answers[continuity]=no&answers[premises]=yes"
case $ROLE in
  none)    PS_TAB=non; PS_A=403; PS_B=403 ;;
  reader)  PS_TAB=oui; PS_A=403; PS_B=404 ;;
  general) PS_TAB=non; PS_A=404; PS_B=404 ;;
  limited) PS_TAB=oui; PS_A=302; PS_B=404 ;;
  *)       PS_TAB=oui; PS_A=302; PS_B=302 ;;
esac
contains "onglet Securite du projet de A" "Contexte securite projet A" $PS_TAB \
  "$(tab Project "$PST" "$(id project_1868_A)")"
contains "onglet Securite du projet de B" "Contexte securite projet B" "$SEE_B" \
  "$(tab Project "$PST" "$(id project_1868_B)")"
expect "securite du projet de A : qualifier" $PS_A \
  "$(code -g -d "qualify=1&projects_id=$(id project_1868_A)&$ps_answers&comment=Contexte securite projet A&_glpi_csrf_token=$(csrf)" "$PSF")"
expect "securite du projet de B : qualifier" $PS_B \
  "$(code -g -d "qualify=1&projects_id=$(id project_1868_B)&$ps_answers&comment=Contexte securite projet B&_glpi_csrf_token=$(csrf)" "$PSF")"
expect "securite du projet sans jeton CSRF" 403 \
  "$(code -g -d "qualify=1&projects_id=$(id project_1868_A)&$ps_answers" "$PSF")"
if [ "$ROLE" = reader ] || [ "$ROLE" = none ]; then
  expect "securite du projet de A : creer les taches" 403 \
    "$(code -d "create_tasks=1&projects_id=$(id project_1868_A)&_glpi_csrf_token=$(csrf)" "$PSF")"
  expect "securite du projet de A : creer un risque" 403 \
    "$(code -d "create_risk=1&projects_id=$(id project_1868_A)&title=Risque refuse securite&probability=possible&impact=high&_glpi_csrf_token=$(csrf)" "$PSF")"
fi
if [ "$ROLE" = limited ] || [ "$ROLE" = admin ]; then
  # Visa forge : la requete est acceptee, la decision est refusee (aucune ligne dans le journal).
  code -d "sign=rejected&gate=framing&comment=Visa forge securite&projects_id=$(id project_1868_A)&_glpi_csrf_token=$(csrf)" "$PSF" > /dev/null
  contains "securite du projet de A : visa hors du groupe RSSI refuse" "grc-project-journal" non \
    "$(tab Project "$PST" "$(id project_1868_A)")"
fi
