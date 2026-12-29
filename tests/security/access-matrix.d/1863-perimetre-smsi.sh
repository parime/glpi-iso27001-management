# shellcheck shell=bash
# Issue #1863 : perimetre du SMSI (exigence 4.3).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# Page testee : front/ismsscope.php
# Lecture avec le droit de lecture de la rubrique Organisation du SMSI et l'acces au SMSI ;
# modification et demande d'approbation avec le droit de modifier ; reponse reservee aux
# approbateurs designes. Le perimetre est celui de l'entite active : celui de B n'est jamais montre
# aux profils de A. Aucun cas n'ecrit de ligne (demandes refusees ou incompletes).
readable front/ismsscope.php
SCOPE_URL="$P/ismsscope.php"
case $ROLE in
  none)
    expect "perimetre du SMSI : enregistrement sans droit" 403 \
      "$(code -d "save_statement=1&statement=x&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    expect "perimetre du SMSI : reponse sans etre approbateur" 403 \
      "$(code -d "answer=1&versions_id=1&decision=approve&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    expect "perimetre du SMSI : brouillon PDF sans droit" 403 "$(code "$SCOPE_URL?draft_pdf=1")" ;;
  reader)
    page=$(body "$SCOPE_URL")
    contains "perimetre du SMSI : etat" 'id="grc-isms-scope-status"' oui "$page"
    contains "perimetre du SMSI : historique" 'id="grc-isms-scope-history"' oui "$page"
    contains "perimetre du SMSI : element de A" "Perimetre securite A" oui "$page"
    contains "perimetre du SMSI : element de B cache" "Perimetre securite B" non "$page"
    contains "perimetre du SMSI en lecture : pas d'ajout" 'name="add_item"' non "$page"
    contains "perimetre du SMSI en lecture : pas de demande" 'name="request_approval"' non "$page"
    expect "perimetre du SMSI : enregistrement en lecture" 403 \
      "$(code -d "save_statement=1&statement=x&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    expect "perimetre du SMSI : ajout en lecture" 403 \
      "$(code -d "add_item=1&kind=included&label=x&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    expect "perimetre du SMSI : retrait en lecture" 403 \
      "$(code -d "remove_item=1&items_row_id=$(id isms_scope_item_A)&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    expect "perimetre du SMSI : version inconnue" 404 "$(code "$SCOPE_URL?pdf=999999999")"
    expect "perimetre du SMSI : brouillon PDF en lecture" 200 "$(code "$SCOPE_URL?draft_pdf=1")" ;;
  general|limited|admin)
    page=$(body "$SCOPE_URL")
    if [ "$ROLE" != admin ]; then
      contains "perimetre du SMSI : element de B cache ($ROLE)" "Perimetre securite B" non "$page"
    fi
    # Element sans objet ni texte : refuse (message), rien n'est ecrit, retour a la page.
    expect "perimetre du SMSI : ajout incomplet" 302 \
      "$(code -d "add_item=1&kind=included&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    # Retrait d'un element de B depuis l'entite active : aucun effet.
    expect "perimetre du SMSI : retrait hors entite" 302 \
      "$(code -d "remove_item=1&items_row_id=$(id isms_scope_item_B)&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")"
    # Demande sans approbateur : refusee (message), rien n'est fige.
    expect "perimetre du SMSI : demande sans approbateur" 302 \
      "$(code -d "request_approval=1&reason=x&_glpi_csrf_token=$(csrf)" "$SCOPE_URL")" ;;
esac
