# shellcheck shell=bash
# Issue #1415 : approbation de la matrice des responsabilites par la direction, historique des
# revisions, revue annuelle et export tableur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# Page testee : front/responsibilityapproval.php
# Lecture avec le droit de lire la matrice ; demande d'approbation avec le droit de la modifier ;
# reponse reservee aux approbateurs designes. Aucun cas ne cree de ligne pour les profils sans droit
# et lecteur (demandes refusees avant toute ecriture).
readable front/responsibilityapproval.php
APPROVAL_URL="$P/responsibilityapproval.php"
case $ROLE in
  none)
    expect "approbation de la matrice : demande sans droit" 403 \
      "$(code -d "request_approval=1&reason=x&approvers[]=2&_glpi_csrf_token=$(csrf)" "$APPROVAL_URL")"
    expect "approbation de la matrice : reponse sans etre approbateur" 403 \
      "$(code -d "answer=1&versions_id=1&decision=approve&_glpi_csrf_token=$(csrf)" "$APPROVAL_URL")"
    expect "matrice en tableur : sans droit" 403 "$(code "$P/responsibilityactivity.export.php?format=csv")" ;;
  reader)
    page=$(body "$APPROVAL_URL")
    contains "approbation de la matrice : historique" 'id="grc-responsibility-history"' oui "$page"
    contains "approbation de la matrice en lecture : pas de demande" 'name="request_approval"' non "$page"
    contains "matrice : etat de la version approuvee" 'id="grc-responsibility-version"' oui \
      "$(body "$P/responsibilityactivity.php")"
    expect "approbation de la matrice : demande en lecture" 403 \
      "$(code -d "request_approval=1&reason=x&approvers[]=2&_glpi_csrf_token=$(csrf)" "$APPROVAL_URL")"
    expect "approbation de la matrice : version inconnue" 404 "$(code "$APPROVAL_URL?pdf=999999999")"
    expect "matrice en tableur : en lecture" 200 "$(code "$P/responsibilityactivity.export.php?format=csv")" ;;
  general|limited|admin)
    # Demande sans approbateur : refusee (message), rien n'est fige, retour a la page.
    expect "approbation de la matrice : demande sans approbateur" 302 \
      "$(code -d "request_approval=1&reason=x&_glpi_csrf_token=$(csrf)" "$APPROVAL_URL")" ;;
esac
