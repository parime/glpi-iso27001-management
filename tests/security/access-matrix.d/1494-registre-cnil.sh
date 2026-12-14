# shellcheck shell=bash
# Issue #1494 : registre des traitements au format du modele de la CNIL. Export ODS et fiche du
# responsable, du representant et du DPO par entite (onglet Personnes de la configuration) suivent
# le droit du registre RGPD : lecture pour exporter et voir, modification pour enregistrer, et
# seulement sur les entites de la session.
# Pages : front/processingactivity.export.php?format=ods, front/config.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
cnil_actors() { # entite, nom
  code -d "update_privacy_register_actors=1&entities_id=$1&actors%5Bdpo%5D%5Blastname%5D=$2&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|general)
    expect "front/processingactivity.export.php?format=ods : sans le droit du registre" 403 \
      "$(code "$P/processingactivity.export.php?format=ods")"
    expect "front/config.php : fiche du DPO sans le droit du registre" 403 \
      "$(cnil_actors "$(id a)" Securite1494)"
    ;;
  reader)
    expect "front/processingactivity.export.php?format=ods : en lecture" 200 \
      "$(code "$P/processingactivity.export.php?format=ods")"
    expect "front/config.php : fiche du DPO en lecture seule" 403 \
      "$(cnil_actors "$(id a)" Securite1494)"
    ;;
  limited)
    expect "front/processingactivity.export.php?format=ods : gestionnaire" 200 \
      "$(code "$P/processingactivity.export.php?format=ods")"
    expect "front/config.php : fiche du DPO d'une entite hors session (refusee, retour a la page)" 302 \
      "$(cnil_actors "$(id b)" Securite1494B)"
    contains "front/config.php : entite B jamais affichee dans le cadre du registre" "Securite1494B" non \
      "$(body "$P/config.php?tab=people&privacy_entity=$(id b)")"
    ;;
  admin)
    expect "front/processingactivity.export.php?format=ods : super-admin" 200 \
      "$(code "$P/processingactivity.export.php?format=ods")"
    ;;
esac
