# shellcheck shell=bash
# Issue #1864 : modifications du SMSI (exigence 6.3). Lecture avec le droit de la rubrique
# « Non-conformites et amelioration », dans les entites de la session ; ecriture (fiche, approbation,
# taches de mise a jour) avec le droit de modifier ET l'entite de la modification visee, jeton CSRF
# verifie par GLPI. Aucune page hors session.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ismschange.php
case $ROLE in
  reader|limited|admin)
    smsi_list=$(body "$P/ismschange.php")
    contains "modifications du SMSI : modification de A" "Modification fictive securite A" oui "$smsi_list"
    contains "modifications du SMSI : modification de B" "Modification fictive securite B" $SEE_B "$smsi_list"
    contains "onglet Analyse d'impact de A" "Tache fictive securite A" oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CIsmsChange' 'GlpiPlugin%5CGrcmanager%5CIsmsChangeTask$1' "$(id ismschange_A)")"
    contains "onglet Analyse d'impact de B" "Tache fictive securite B" $SEE_B \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CIsmsChange' 'GlpiPlugin%5CGrcmanager%5CIsmsChangeTask$1' "$(id ismschange_B)")"
    ;;
esac
case $ROLE in
  none)
    expect "front/ismschange.form.php : fiche de A sans droit" 403 "$(code "$P/ismschange.form.php?id=$(id ismschange_A)")"
    contains "onglet Analyse d'impact de A sans droit" "Tache fictive securite A" non \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CIsmsChange' 'GlpiPlugin%5CGrcmanager%5CIsmsChangeTask$1' "$(id ismschange_A)")"
    expect "front/ismschangetask.form.php : sans droit" 403 \
      "$(code -d "create_tasks=1&areas[]=soa&plugin_grcmanager_ismschanges_id=$(id ismschange_A)&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")" ;;
  reader|limited)
    expect "front/ismschange.form.php : fiche de A" 200 "$(code "$P/ismschange.form.php?id=$(id ismschange_A)")"
    expect "front/ismschange.form.php : fiche de B (autre entite)" 403 "$(code "$P/ismschange.form.php?id=$(id ismschange_B)")" ;;
  admin)
    expect "front/ismschange.form.php : fiche de B : super-admin" 200 "$(code "$P/ismschange.form.php?id=$(id ismschange_B)")" ;;
esac
expect "front/ismschange.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/ismschange.form.php")"
expect "front/ismschangetask.form.php : taches sans jeton CSRF" 403 \
  "$(code -d "create_tasks=1&areas[]=soa&plugin_grcmanager_ismschanges_id=$(id ismschange_A)" "$P/ismschangetask.form.php")"
case $ROLE in
  reader)
    expect "front/ismschange.form.php : ajout en lecture seule" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschange.form.php : approbation en lecture seule" 403 \
      "$(code -d "approve_change=1&id=$(id ismschange_A)&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschange.form.php : suppression en lecture seule" 403 \
      "$(code -d "purge=1&id=$(id ismschange_A)&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschangetask.form.php : taches en lecture seule" 403 \
      "$(code -d "create_tasks=1&areas[]=soa&plugin_grcmanager_ismschanges_id=$(id ismschange_A)&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")"
    expect "front/ismschangetask.form.php : modifier une tache en lecture seule" 403 \
      "$(code -d "update=1&id=$(id ismschangetask_A)&status=done&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")" ;;
  limited)
    expect "front/ismschange.form.php : approbation d'une modification de B (autre entite)" 403 \
      "$(code -d "approve_change=1&id=$(id ismschange_B)&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschange.form.php : modification de B (autre entite)" 403 \
      "$(code -d "update=1&id=$(id ismschange_B)&name=x&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschange.form.php : suppression de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id ismschange_B)&_glpi_csrf_token=$(csrf)" "$P/ismschange.form.php")"
    expect "front/ismschangetask.form.php : taches sur une modification de B" 403 \
      "$(code -d "create_tasks=1&areas[]=soa&plugin_grcmanager_ismschanges_id=$(id ismschange_B)&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")"
    expect "front/ismschangetask.form.php : modifier une tache de B" 403 \
      "$(code -d "update=1&id=$(id ismschangetask_B)&status=done&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")"
    expect "front/ismschangetask.form.php : supprimer une tache de B" 403 \
      "$(code -d "purge=1&id=$(id ismschangetask_B)&_glpi_csrf_token=$(csrf)" "$P/ismschangetask.form.php")" ;;
esac
