# shellcheck shell=bash
# Issue #1869 : veille reglementaire (A.5.31, 4.2). Lecture avec le droit de la rubrique
# « Reglementations », dans les entites de la session ; ecriture (fiche, qualification, actions, tri des
# publications) avec le droit de modifier ET l'entite de l'evolution visee, jeton CSRF verifie par GLPI.
# Aucune page hors session.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/regulatorychange.php
veille_tab() {
  tab 'GlpiPlugin%5CGrcmanager%5CRegulatoryChange' 'GlpiPlugin%5CGrcmanager%5CRegulatoryChangeTask$1' "$1"
}
veille_form="$P/regulatorychange.form.php"
veille_task="$P/regulatorychangetask.form.php"
veille_item="$P/regulatoryfeeditem.form.php"
veille_fk=plugin_grcmanager_regulatorychanges_id
case $ROLE in
  reader|limited|admin)
    veille_list=$(body "$P/regulatorychange.php")
    contains "veille reglementaire : evolution de A" "Evolution fictive securite A" oui "$veille_list"
    contains "veille reglementaire : evolution de B" "Evolution fictive securite B" $SEE_B "$veille_list"
    contains "onglet Actions de A" "Action fictive securite A" oui "$(veille_tab "$(id regulatorychange_A)")"
    contains "onglet Actions de B" "Action fictive securite B" $SEE_B "$(veille_tab "$(id regulatorychange_B)")"
    ;;
esac
case $ROLE in
  none)
    expect "front/regulatorychange.form.php : fiche de A sans droit" 403 "$(code "$veille_form?id=$(id regulatorychange_A)")"
    contains "onglet Actions de A sans droit" "Action fictive securite A" non "$(veille_tab "$(id regulatorychange_A)")"
    expect "front/regulatorychangetask.form.php : sans droit" 403 \
      "$(code -d "create_tasks=1&choices[]=soa&$veille_fk=$(id regulatorychange_A)&_glpi_csrf_token=$(csrf)" "$veille_task")"
    expect "front/regulatoryfeeditem.form.php : ecarter sans droit" 403 \
      "$(code -d "dismiss=$(id regulatoryfeeditem)&_glpi_csrf_token=$(csrf)" "$veille_item")" ;;
  reader|limited)
    expect "front/regulatorychange.form.php : fiche de A" 200 "$(code "$veille_form?id=$(id regulatorychange_A)")"
    expect "front/regulatorychange.form.php : fiche de B (autre entite)" 403 "$(code "$veille_form?id=$(id regulatorychange_B)")" ;;
  admin)
    expect "front/regulatorychange.form.php : fiche de B : super-admin" 200 "$(code "$veille_form?id=$(id regulatorychange_B)")" ;;
esac
expect "front/regulatorychange.form.php : ajout sans jeton CSRF" 403 "$(code -d "add=1&name=x&entities_id=$(id a)" "$veille_form")"
expect "front/regulatorychangetask.form.php : actions sans jeton CSRF" 403 \
  "$(code -d "create_tasks=1&choices[]=soa&$veille_fk=$(id regulatorychange_A)" "$veille_task")"
expect "front/regulatoryfeeditem.form.php : tri sans jeton CSRF" 403 "$(code -d "dismiss=$(id regulatoryfeeditem)" "$veille_item")"
case $ROLE in
  reader)
    expect "front/regulatorychange.form.php : ajout en lecture seule" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychange.form.php : qualification en lecture seule" 403 \
      "$(code -d "qualify=not_applicable&reason=x&id=$(id regulatorychange_A)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychange.form.php : cloture en lecture seule" 403 \
      "$(code -d "close_change=1&closing_comment=x&id=$(id regulatorychange_A)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychange.form.php : suppression en lecture seule" 403 \
      "$(code -d "purge=1&id=$(id regulatorychange_A)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychangetask.form.php : actions en lecture seule" 403 \
      "$(code -d "create_tasks=1&choices[]=soa&$veille_fk=$(id regulatorychange_A)&_glpi_csrf_token=$(csrf)" "$veille_task")"
    expect "front/regulatorychangetask.form.php : modifier une action en lecture seule" 403 \
      "$(code -d "update=1&id=$(id regulatorychangetask_A)&status=done&_glpi_csrf_token=$(csrf)" "$veille_task")"
    expect "front/regulatoryfeeditem.form.php : suivre en lecture seule" 403 \
      "$(code -d "follow=$(id regulatoryfeeditem)&_glpi_csrf_token=$(csrf)" "$veille_item")"
    expect "front/regulatoryfeeditem.form.php : ecarter en lecture seule" 403 \
      "$(code -d "dismiss=$(id regulatoryfeeditem)&_glpi_csrf_token=$(csrf)" "$veille_item")" ;;
  limited)
    expect "front/regulatorychange.form.php : qualification de B (autre entite)" 403 \
      "$(code -d "qualify=not_applicable&reason=x&id=$(id regulatorychange_B)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychange.form.php : modification de B (autre entite)" 403 \
      "$(code -d "update=1&id=$(id regulatorychange_B)&name=x&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychange.form.php : suppression de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id regulatorychange_B)&_glpi_csrf_token=$(csrf)" "$veille_form")"
    expect "front/regulatorychangetask.form.php : actions sur une evolution de B" 403 \
      "$(code -d "create_tasks=1&choices[]=soa&$veille_fk=$(id regulatorychange_B)&_glpi_csrf_token=$(csrf)" "$veille_task")"
    expect "front/regulatorychangetask.form.php : modifier une action de B" 403 \
      "$(code -d "update=1&id=$(id regulatorychangetask_B)&status=done&_glpi_csrf_token=$(csrf)" "$veille_task")"
    expect "front/regulatorychangetask.form.php : supprimer une action de B" 403 \
      "$(code -d "purge=1&id=$(id regulatorychangetask_B)&_glpi_csrf_token=$(csrf)" "$veille_task")" ;;
esac
