# shellcheck shell=bash
# Issue #2026 : page de l'approbateur d'un plan de continuite, dependances du plan, signature de l'avis du
# DPO et ajout du groupe DPO aux notifications. La page de l'approbateur est refusee sans droit sur la
# continuite et sans version en attente ; le PDF d'une version qui n'attend pas la personne n'existe pas
# pour elle, quel que soit son profil. Fragment charge par tests/security/access-matrix.sh.
readable front/continuityplanapproval.php
expect "front/continuityplanapproval.php : PDF d'une version qui n'attend pas la personne" 404 \
  "$(code "$P/continuityplanapproval.php?pdf=999999999")"
expect "front/continuityplanapproval.php : reponse sans jeton CSRF" 403 \
  "$(code -d "answer=1&decision=approve&versions_id=1" "$P/continuityplanapproval.php")"
expect "front/continuityplanapproval.php : reponse a une version qui n'attend pas la personne" 302 \
  "$(code -d "answer=1&decision=approve&versions_id=999999999&_glpi_csrf_token=$(csrf)" "$P/continuityplanapproval.php")"
dep_post() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/continuityplan.form.php"
}
case $ROLE in
  none|general|reader)
    for action in "add_dependencies=1&dependencies[]=Computer:1" "remove_dependency=1" "order_dependencies=1&orders[1]=2"; do
      expect "dependances d'un plan de A sans pouvoir le modifier : ${action%%=*}" 403 \
        "$(dep_post "$action&id=$(id continuityplan_A)")"
    done ;;
  limited)
    for action in "add_dependencies=1&dependencies[]=Computer:1" "remove_dependency=1" "order_dependencies=1&orders[1]=2"; do
      expect "dependances d'un plan de B : ${action%%=*}" 403 "$(dep_post "$action&id=$(id continuityplan_B)")"
    done
    expect "dependances d'un plan de A (gestionnaire de A)" 302 \
      "$(dep_post "add_dependencies=1&dependencies[]=Computer:999999999&id=$(id continuityplan_A)")" ;;
  admin)
    expect "dependances d'un plan sans jeton CSRF" 403 \
      "$(code -d "add_dependencies=1&id=$(id continuityplan_A)" "$P/continuityplan.form.php")" ;;
esac
# Avis du DPO : sans AIPD enregistree il n'y a rien a signer, et sans droit la page est refusee avant.
sign=404
case $ROLE in none|general|reader) sign=403 ;; esac
expect "front/dpia.form.php : signer l'avis du DPO" $sign \
  "$(code -d "sign_opinion=1&plugin_grcmanager_processingactivities_id=$(id processing_A)&_glpi_csrf_token=$(csrf)" "$P/dpia.form.php")"
expect "ajouter le groupe DPO aux notifications sans jeton CSRF" 403 \
  "$(code -d "add_dpo_notifications=1&notifications[]=1" "$P/config.php")"
case $ROLE in
  none|general|reader|limited)
    expect "ajouter le groupe DPO aux notifications sans le droit de configuration" 403 \
      "$(code -d "add_dpo_notifications=1&notifications[]=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
