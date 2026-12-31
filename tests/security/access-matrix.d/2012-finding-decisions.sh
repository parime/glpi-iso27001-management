# shellcheck shell=bash
# Issue #2012 : suites donnees aux constats (risque accepte, faux positif, non-conformite), contre-tests
# et archivage de l'historique des tests automatiques. Fragment charge par tests/security/access-matrix.sh
# (memes fonctions et variables). Seuls des envois refuses sont tentes.
P=${P:-$BASE/plugins/grcmanager/front}
decision_post() { # champs, avec le jeton CSRF
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/scannerimport.php"
}
if [ "$ROLE" = reader ]; then
  DECISIONS="$(body "$P/scannerimport.php?source=all&status=all")"
  contains "constats : motif du faux positif de A" "Motif securite A" oui "$DECISIONS"
  contains "constats : contre-test de A" "Contre-test securite A" oui "$DECISIONS"
  contains "constats : motif du faux positif de B (autre entite)" "Motif securite B" non "$DECISIONS"
  contains "constats : contre-test de B (autre entite)" "Contre-test securite B" non "$DECISIONS"
  contains "constats : constat de B demande par son numero" "Constat decision securite B" non \
    "$(body "$P/scannerimport.php?status=all&finding=$(id decision_B)")"
  contains "constats : aucune action en lecture seule" 'name="finding_reopen"' non "$DECISIONS"
fi
case $ROLE in
  none|reader)
    expect "front/scannerimport.php : faux positif sans droit" 403 \
      "$(decision_post "finding_decision=1&decision=false_positive&decision_reason=Non&finding=$(id scannerfinding_A)")"
    expect "front/scannerimport.php : risque accepte sans droit" 403 \
      "$(decision_post "finding_decision=1&decision=accepted&decision_reason=Non&review_date=2099-01-01&finding=$(id scannerfinding_A)")"
    expect "front/scannerimport.php : reouverture d'un faux positif sans droit" 403 \
      "$(decision_post "finding_reopen=1&finding=$(id decision_A)")"
    expect "front/scannerimport.php : non-conformite sans droit" 403 \
      "$(decision_post "finding_nonconformity=1&finding=$(id scannerfinding_A)")"
    expect "front/controlautotest.form.php : archiver l'historique sans droit" 403 \
      "$(code -d "archive_history=1&id=1&_glpi_csrf_token=$(csrf)" "$P/controlautotest.form.php")" ;;
  limited)
    # Droit d'ecriture dans l'entite A seulement : rien sur un constat de B.
    expect "front/scannerimport.php : faux positif sur un constat de B" 403 \
      "$(decision_post "finding_decision=1&decision=false_positive&decision_reason=Non&finding=$(id scannerfinding_B)")"
    expect "front/scannerimport.php : reouverture d'un faux positif de B" 403 \
      "$(decision_post "finding_reopen=1&finding=$(id decision_B)")"
    expect "front/scannerimport.php : non-conformite sur un constat de B" 403 \
      "$(decision_post "finding_nonconformity=1&finding=$(id scannerfinding_B)")" ;;
esac
expect "front/scannerimport.php : decision sans jeton CSRF" 403 \
  "$(code -d "finding_reopen=1&finding=$(id decision_A)" "$P/scannerimport.php")"
