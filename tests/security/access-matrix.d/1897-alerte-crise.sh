# shellcheck shell=bash
# Issue #1897 : alerte de crise. Lancer, appeler un suppleant et terminer : droit de modifier la
# continuite et le plan. Suivre : lecture. Repondre : la personne appelee seulement (iso-sans-droit pour
# l'alerte de A, sans aucun droit sur le plugin), jamais en ouvrant une adresse.
# Page : front/crisisalert.form.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
ca_page() { # parametres
  body "$P/crisisalert.form.php?$1"
}
ca_code() { # parametres
  code "$P/crisisalert.form.php?$1"
}
ca_post() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/crisisalert.form.php"
}
ca_tab() { # id du plan
  tab GlpiPlugin%5CGrcmanager%5CContinuityPlan 'GlpiPlugin%5CGrcmanager%5CCrisisAlert$1' "$1"
}
ca_plan="itemtype=GlpiPlugin%5CGrcmanager%5CContinuityPlan&items_id"
expect "front/crisisalert.form.php : ses propres alertes, toute session" 200 "$(code "$P/crisisalert.form.php")"
expect "front/crisisalert.form.php : alerte inexistante" 404 "$(ca_code id=999999)"
expect "front/crisisalert.form.php : source inconnue" 403 "$(ca_code 'itemtype=Computer&items_id=1')"
expect "front/crisisalert.form.php : repondre sans jeton CSRF" 403 \
  "$(code -d "id=$(id crisisalert_A)&answer=available" "$P/crisisalert.form.php")"
expect "front/crisisalert.form.php : terminer sans jeton CSRF" 403 \
  "$(code -d "id=$(id crisisalert_A)&stop=1" "$P/crisisalert.form.php")"
if [ "$ROLE" != admin ]; then
  expect "front/crisisalert.form.php : alerte de B" 403 "$(ca_code "id=$(id crisisalert_B)")"
  expect "front/crisisalert.form.php : repondre a l'alerte de B" 403 "$(ca_post "id=$(id crisisalert_B)&answer=available")"
  expect "front/crisisalert.form.php : terminer l'alerte de B" 403 "$(ca_post "id=$(id crisisalert_B)&stop=1")"
  expect "front/crisisalert.form.php : appeler un suppleant de B" 403 "$(ca_post "id=$(id crisisalert_B)&call_next=0")"
  expect "front/crisisalert.form.php : preparer une alerte sur le plan de B" 403 "$(ca_code "$ca_plan=$(id continuityplan_B)")"
  expect "front/crisisalert.form.php : lancer une alerte sur le plan de B" 403 \
    "$(ca_post "launch=1&confirm=1&kind=real&$ca_plan=$(id continuityplan_B)")"
  contains "onglet Alertes de crise du plan de B" "Alerte securite B" non "$(ca_tab "$(id continuityplan_B)")"
fi
case $ROLE in
  none|general|reader)
    expect "front/crisisalert.form.php : preparer une alerte sans le droit de modifier" 403 \
      "$(ca_code "$ca_plan=$(id continuityplan_A)")"
    expect "front/crisisalert.form.php : lancer une alerte sans le droit de modifier" 403 \
      "$(ca_post "launch=1&confirm=1&kind=real&$ca_plan=$(id continuityplan_A)")"
    expect "front/crisisalert.form.php : terminer l'alerte de A sans le droit de modifier" 403 \
      "$(ca_post "id=$(id crisisalert_A)&stop=1")"
    expect "front/crisisalert.form.php : appeler un suppleant sans le droit de modifier" 403 \
      "$(ca_post "id=$(id crisisalert_A)&call_next=0")"
    ;;
esac
case $ROLE in
  none)
    ca_html=$(ca_page "id=$(id crisisalert_A)")
    contains "alerte de A : la personne appelee lit le message" "Message securite A" oui "$ca_html"
    contains "alerte de A : la personne appelee peut repondre" 'name="answer"' oui "$ca_html"
    contains "alerte de A : aucun suivi pour la personne appelee" "grc-crisis-alert-tracking" non "$ca_html"
    contains "alerte de A : ouvrir la page ou une adresse ne repond pas" 'data-state="notified"' oui \
      "$(ca_page "id=$(id crisisalert_A)&answer=available")"
    contains "Mon espace GRC : alerte a confirmer" "crisisalert.form.php?id=$(id crisisalert_A)" oui "$(body "$P/myspace.php")"
    expect "front/crisisalert.form.php : repondre a son alerte" 302 "$(ca_post "id=$(id crisisalert_A)&answer=received")"
    contains "alerte de A : reponse enregistree" 'data-state="notified"' non "$(ca_page "id=$(id crisisalert_A)")"
    contains "onglet Alertes de crise du plan de A : rien sans droit" "Alerte securite A" non "$(ca_tab "$(id continuityplan_A)")"
    ;;
  general)
    expect "front/crisisalert.form.php : alerte de A sans le droit de la continuite" 403 "$(ca_code "id=$(id crisisalert_A)")"
    ;;
  reader|limited)
    ca_html=$(ca_page "id=$(id crisisalert_A)")
    contains "alerte de A : suivi" "Chaine securite A" oui "$ca_html"
    contains "alerte de A : personne ne repond a la place d'un autre" 'name="answer"' non "$ca_html"
    expect "front/crisisalert.form.php : repondre a la place d'un autre" 403 "$(ca_post "id=$(id crisisalert_A)&answer=available")"
    contains "onglet Alertes de crise du plan de A" "Alerte securite A" oui "$(ca_tab "$(id continuityplan_A)")"
    if [ "$ROLE" = reader ]; then
      contains "alerte de A : pas de bouton Terminer en lecture" 'name="stop"' non "$ca_html"
    else
      contains "alerte de A : bouton Terminer (gestionnaire de A)" 'name="stop"' oui "$ca_html"
      expect "front/crisisalert.form.php : preparer une alerte sur le plan de A" 200 "$(ca_code "$ca_plan=$(id continuityplan_A)")"
      expect "front/crisisalert.form.php : lancer sans cocher la confirmation" 302 \
        "$(ca_post "launch=1&kind=real&$ca_plan=$(id continuityplan_A)")"
    fi
    ;;
  admin)
    contains "alerte de B : suivi (super-admin)" "Chaine securite B" oui "$(ca_page "id=$(id crisisalert_B)")"
    contains "configuration, Risques et incidents : reglage des alertes de crise" 'name="crisis_alert_enabled"' oui \
      "$(body "$P/config.php?tab=risks")"
    ;;
esac
