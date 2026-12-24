# shellcheck shell=bash
# Issue #1824 : execution d'une demande RGPD dans GLPI (onglet « Execution dans GLPI », export du droit
# d'acces, apercu et anonymisation). Droit RGPD et entite de la demande ; l'anonymisation exige aussi la
# suppression definitive dans le registre RGPD, la modification du compte et l'empreinte de l'apercu.
# Aucune anonymisation reelle ici : l'empreinte envoyee est fausse ou le profil n'a pas le droit.
# Page couverte : front/datasubjectexecution.form.php. Fragment charge par tests/security/access-matrix.sh.
X="$P/datasubjectexecution.form.php"
TAB_ID='GlpiPlugin%5CGrcmanager%5CDataSubjectExecution$1'
see_a=oui; update_a=302; json_a=200
case $ROLE in
  none|general) see_a=non; update_a=403; json_a=403 ;;
  reader)       update_a=403; json_a=403 ;;
esac
tab_a=$(tab 'GlpiPlugin%5CGrcmanager%5CDataSubjectRequest' "$TAB_ID" "$(id dsr_A)")
contains "onglet Execution dans GLPI de la demande de A : personne concernee" "iso-rgpd-personne-a" $see_a "$tab_a"
contains "onglet Execution dans GLPI de la demande de B : personne concernee" "iso-rgpd-personne-b" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDataSubjectRequest' "$TAB_ID" "$(id dsr_B)")"
expect "personne concernee de la demande de A (meme compte)" $update_a \
  "$(code -d "set_subject=1&id=$(id dsr_A)&users_id_subject=$(id dsr_subject_A)&_glpi_csrf_token=$(csrf)" "$X")"
expect "personne concernee de la demande de B (meme compte)" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
  "$(code -d "set_subject=1&id=$(id dsr_B)&users_id_subject=$(id dsr_subject_B)&_glpi_csrf_token=$(csrf)" "$X")"
expect "personne concernee sans jeton CSRF" 403 \
  "$(code -d "set_subject=1&id=$(id dsr_A)&users_id_subject=$(id dsr_subject_A)" "$X")"
expect "export JSON des donnees de la personne de A" $json_a "$(code "$X?json=$(id dsr_A)")"
expect "apercu de l'anonymisation, demande de A" $json_a "$(code "$X?preview=$(id dsr_A)")"
if [ "$ROLE" != admin ]; then
  expect "export JSON des donnees de la personne de B" 403 "$(code "$X?json=$(id dsr_B)")"
  expect "rapport PDF des donnees de la personne de B" 403 \
    "$(code -d "export_pdf=1&id=$(id dsr_B)&_glpi_csrf_token=$(csrf)" "$X")"
  expect "apercu de l'anonymisation, demande de B" 403 "$(code "$X?preview=$(id dsr_B)")"
  expect "anonymisation, demande de B" 403 \
    "$(code -d "erase=1&confirm=1&id=$(id dsr_B)&users_id_subject=$(id dsr_subject_B)&fingerprint=x&_glpi_csrf_token=$(csrf)" "$X")"
fi
expect "anonymisation sans jeton CSRF" 403 \
  "$(code -d "erase=1&confirm=1&id=$(id dsr_A)&users_id_subject=$(id dsr_subject_A)&fingerprint=x" "$X")"
# Avec le droit de modifier la demande : refusee sans rien changer (droit sur le compte manquant, ou
# empreinte de l'apercu fausse pour le super-admin) ; la personne garde son nom.
expect "anonymisation refusee, demande de A" $update_a \
  "$(code -d "erase=1&confirm=1&id=$(id dsr_A)&users_id_subject=$(id dsr_subject_A)&fingerprint=x&_glpi_csrf_token=$(csrf)" "$X")"
contains "personne de A toujours nommee apres le refus" "iso-rgpd-personne-a" $see_a \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDataSubjectRequest' "$TAB_ID" "$(id dsr_A)")"
