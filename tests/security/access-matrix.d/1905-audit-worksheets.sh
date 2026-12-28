# shellcheck shell=bash
# Issue #1905 : relecture des feuilles de travail d'un audit (front/auditchecklist.form.php). Hors de
# l'equipe d'audit, toute action est refusee. glpi, responsable de l'audit, valide la feuille preparee par
# un autre, jamais la sienne, meme avec un formulaire forge ; une feuille validee est figee et ne se
# rouvre qu'avec un motif.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
WSF="$P/auditchecklist.form.php"
ws_tab() { tab GlpiPlugin%5CGrcmanager%5CAudit 'GlpiPlugin%5CGrcmanager%5CAuditChecklist$1' "$(id audit_1905)"; }
ws_post() { # donnees
  code -d "$1&plugin_grcmanager_audits_id=$(id audit_1905)&_glpi_csrf_token=$(csrf)" "$WSF"
}
WS_OWN=$(id worksheet_1905_own)
WS_OTHER=$(id worksheet_1905_other)
if [ "$ROLE" != admin ]; then
  expect "feuille de travail : valider hors de l'equipe" 403 "$(ws_post "review=1&id=$WS_OTHER&fingerprint=x")"
  expect "feuille de travail : rouvrir hors de l'equipe" 403 \
    "$(ws_post "reopen=1&id=$WS_OTHER&reason=Motif de reouverture securite")"
else
  page=$(ws_tab)
  contains "sa propre feuille : aucun bouton de validation" "grc-worksheet-fingerprint-$WS_OWN\"" non "$page"
  contains "feuille d'un autre : bouton de validation" "grc-worksheet-fingerprint-$WS_OTHER\"" oui "$page"
  print=$(grep -o "grc-worksheet-fingerprint-$WS_OTHER\" value=\"[0-9a-f]*" <<< "$page" | sed 's/.*value="//')
  expect "sa propre feuille : validation forgee" 302 "$(ws_post "review=1&id=$WS_OWN&fingerprint=$print")"
  expect "sa propre feuille : modification forgee" 302 \
    "$(ws_post "update=1&id=$WS_OWN&result=compliant&label=Feuille securite own&question=Question feuille securite&users_id_preparer=3&users_id_reviewer=2&date_review=2030-01-01 10:00:00")"
  contains "sa propre feuille : toujours pas validee" "grc-worksheet-reviewed" non "$(ws_tab)"
  expect "feuille d'un autre : valider" 302 "$(ws_post "review=1&id=$WS_OTHER&fingerprint=$print")"
  contains "feuille d'un autre : validee" "grc-worksheet-reviewed" oui "$(ws_tab)"
  ws_post "update=1&id=$WS_OTHER&result=nc_major&comment=Feuille figee modifiee" > /dev/null
  ws_post "purge=1&id=$WS_OTHER" > /dev/null
  ws_post "reopen=1&id=$WS_OTHER&reason=" > /dev/null
  page=$(ws_tab)
  contains "feuille validee : non modifiee" "Feuille figee modifiee" non "$page"
  contains "feuille validee : ni supprimee ni rouverte sans motif" "grc-worksheet-reviewed" oui "$page"
  expect "feuille validee : rouvrir avec un motif" 302 \
    "$(ws_post "reopen=1&id=$WS_OTHER&reason=Motif de reouverture securite")"
  page=$(ws_tab)
  contains "feuille rouverte" "grc-worksheet-reviewed" non "$page"
  contains "motif garde dans l'historique de la feuille" "Motif de reouverture securite" oui "$page"
fi
