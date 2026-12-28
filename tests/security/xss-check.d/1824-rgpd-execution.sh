# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1824 : nom de la personne concernee et titre de la demande pieges, dans l'onglet
# « Execution dans GLPI » et dans l'apercu de l'anonymisation.
check "onglet Execution dans GLPI d'une demande RGPD piegee" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDataSubjectRequest' 'GlpiPlugin%5CGrcmanager%5CDataSubjectExecution$1' "$(xid dsr_execution)")"
# GLPI 12 fait ressaisir le mot de passe avant cet apercu, comme avant la fiche d'un utilisateur.
case $(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" "$BASE/front/user.form.php?id=2") in
  */ReAuth/*)
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' --data-urlencode "user_input=glpi" \
      -d "_glpi_csrf_token=x" "$BASE/ReAuth/Verify" ;;
esac
check "apercu de l'anonymisation d'une personne au nom piege" "$P/datasubjectexecution.form.php?preview=$(xid dsr_execution)"
