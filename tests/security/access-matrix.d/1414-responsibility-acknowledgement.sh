# shellcheck shell=bash
# Issue #1414 : prise de connaissance des responsabilites de la matrice.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# Chacun voit ses propres affectations depuis « Mon espace GRC », sans droit sur le
# plugin ; la relance des personnes en attente exige le droit de modifier la matrice.
# Page testee : front/responsibilityacknowledgement.form.php
ACK_URL="$P/responsibilityacknowledgement.form.php"
case $ROLE in
  none)
    page=$(body "$P/myspace.php")
    contains "mon espace : bloc mes responsabilites" 'id="grc-my-responsibilities"' oui "$page"
    contains "mon espace : sa propre activite" "Activite securite A" oui "$page"
    contains "mon espace : activite confiee a un autre" "Activite securite B" non "$page"
    expect "relance des personnes en attente : sans droit" 403 \
      "$(code -d "remind=1&_glpi_csrf_token=$(csrf)" "$ACK_URL")"
    # Confirmation avec une empreinte qui n'est pas celle de ses affectations : refusee, rien n'est
    # enregistre (la matrice verifie ensuite qu'un profil sans droit ne cree aucune ligne ; la
    # confirmation reussie est couverte par ResponsibilityAcknowledgementTest).
    expect "confirmer une autre version de ses responsabilites" 302       "$(code -d "acknowledge=1&confirm_read=1&fingerprint=0000&_glpi_csrf_token=$(csrf)" "$ACK_URL")"
    contains "mon espace : version d'autrui non enregistree" 'data-status="acknowledged"' non       "$(body "$P/myspace.php")" ;;
  reader)
    page=$(body "$P/myspace.php")
    contains "mon espace du lecteur : sa propre activite" 'data-status=' oui "$page"
    matrix_page=$(body "$P/responsibilityactivity.php")
    contains "matrice : suivi de la prise de connaissance" 'id="grc-responsibility-acknowledgement"' oui "$matrix_page"
    contains "matrice en lecture : pas de relance" 'name="remind"' non "$matrix_page"
    expect "relance des personnes en attente : en lecture" 403 \
      "$(code -d "remind=1&_glpi_csrf_token=$(csrf)" "$ACK_URL")" ;;
  general|limited|admin)
    # Notification de relance desactivee par defaut : rien ne part, retour a la matrice.
    expect "relance des personnes en attente" 302 "$(code -d "remind=1&_glpi_csrf_token=$(csrf)" "$ACK_URL")" ;;
esac
