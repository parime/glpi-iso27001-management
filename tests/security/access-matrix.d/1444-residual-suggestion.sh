# shellcheck shell=bash
# Issue #1444 : cotation residuelle proposee (donnees de setup.d/1444-residual-suggestion.php).
# Onglet « Risque residuel propose » lisible avec le droit du registre des risques, dans les entites
# de la session ; alerte « mesure en echec » sur la fiche ; accepter : droit de modifier le risque
# (risque sans proprietaire), jeton CSRF verifie par GLPI. Aucun cas n'enregistre de cotation : seuls
# des envois refuses sont tentes, et la proposition affichee est comparee avant et apres.
RS='GlpiPlugin%5CGrcmanager%5CRiskResidualSuggestion$1'
RK='GlpiPlugin%5CGrcmanager%5CRisk'
see_rs=non; case $ROLE in reader|limited|admin) see_rs=oui ;; esac
rs_tab() { tab "$RK" "$RS" "$1"; }
contains "onglet Risque residuel propose du risque de A" 'id="grc-risk-residual-suggestion"' $see_rs \
  "$(rs_tab "$(id suggestion_risk_A)")"
contains "onglet Risque residuel propose du risque de B (autre entite)" 'id="grc-risk-residual-suggestion"' $SEE_B \
  "$(rs_tab "$(id suggestion_risk_B)")"
contains "onglet Risque residuel propose de A : alerte mesure en echec" 'id="grc-risk-failing-control-alert"' $see_rs \
  "$(rs_tab "$(id suggestion_risk_A)")"
case $ROLE in
  reader|limited|admin)
    contains "fiche du risque de A : alerte mesure en echec" 'id="grc-risk-failing-control-alert"' oui \
      "$(tab "$RK" "$RK\$main" "$(id suggestion_risk_A)")"
    contains "fiche du risque de A : resume de la proposition" 'id="grc-risk-residual-suggestion-summary"' oui \
      "$(tab "$RK" "$RK\$main" "$(id suggestion_risk_A)")" ;;
esac
contains "onglet Risque residuel propose de A : bouton d'acceptation" 'name="accept_suggestion"' \
  "$(case $ROLE in limited|admin) echo oui ;; *) echo non ;; esac)" "$(rs_tab "$(id suggestion_risk_A)")"

accept_post() { # id du risque, jeton
  code -d "accept_suggestion=1&risks_id=$1&residual_probability=rare&residual_impact=low&_glpi_csrf_token=$2" \
    "$P/riskresidualsuggestion.form.php"
}
expect "front/riskresidualsuggestion.form.php : acceptation sans jeton CSRF" 403 \
  "$(code -d "accept_suggestion=1&risks_id=$(id suggestion_risk_A)&residual_probability=rare&residual_impact=low" \
    "$P/riskresidualsuggestion.form.php")"
case $ROLE in
  none|general)
    expect "front/riskresidualsuggestion.form.php : sans le droit des risques" 403 \
      "$(code "$P/riskresidualsuggestion.form.php")"
    expect "front/riskresidualsuggestion.form.php : acceptation sans le droit des risques" 403 \
      "$(accept_post "$(id suggestion_risk_A)" "$(csrf)")" ;;
  reader)
    expect "front/riskresidualsuggestion.form.php : acceptation par le lecteur" 403 \
      "$(accept_post "$(id suggestion_risk_A)" "$(csrf)")" ;;
  limited)
    expect "front/riskresidualsuggestion.form.php : acceptation sur le risque de B (autre entite)" 403 \
      "$(accept_post "$(id suggestion_risk_B)" "$(csrf)")"
    # Valeurs qui ne sont pas la proposition : refusees (« la proposition a change »), rien n'est ecrit.
    accept_post "$(id suggestion_risk_A)" "$(csrf)" > /dev/null
    contains "acceptation de valeurs autres que la proposition : bouton toujours present" 'name="accept_suggestion"' oui \
      "$(rs_tab "$(id suggestion_risk_A)")" ;;
  admin)
    expect "front/riskresidualsuggestion.form.php : sans acceptation, retour au registre" 302 \
      "$(code "$P/riskresidualsuggestion.form.php")" ;;
esac

# Lien direct de la configuration (onglet Connecteurs) vers la page de la surface d'attaque externe,
# masquée du menu tant que la recherche est désactivée.
case $ROLE in
  admin)
    contains "configuration, onglet connectors : lien vers la surface d'attaque externe" \
      'id="grc-attack-surface-page-link"' oui "$(body "$P/config.php?tab=connectors")" ;;
esac
