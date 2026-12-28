# shellcheck shell=bash
# Issue #1875 : reponses CAIQ (front/ccmanswer.php, front/ccmanswer.form.php, front/ccmanswer.export.php).
# Droit general du plugin, dans l'entite du registre ; le modele fournisseur demande en plus le droit de
# creer des risques fournisseurs, le choix du fichier celui de modifier la configuration.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ccmanswer.php front/ccmanswer.export.php "front/ccmanswer.form.php?id=$(id ccm_A)"
SEE_CCM=oui
EDIT_CCM=403
EDIT_CCM_B=403
case $ROLE in
  none) SEE_CCM=non ;;
  limited|general) EDIT_CCM=302 ;;
  admin) EDIT_CCM=302; EDIT_CCM_B=302 ;;
esac
contains "export CAIQ : registre de A" "reponse-caiq-A" $SEE_CCM \
  "$(body "$P/ccmanswer.export.php?entities_id=$(id ccm_entity_A)")"
contains "export CAIQ : registre de B" "reponse-caiq-B" "$SEE_B" \
  "$(body "$P/ccmanswer.export.php?entities_id=$(id ccm_entity_B)")"
# Meme valeur que le jeu de donnees : l'etat ne change pas.
ccm_update() {
  code -d "update=1&id=$(id "ccm_$1")&implementation=reponse-caiq-$1&_glpi_csrf_token=$(csrf)" "$P/ccmanswer.form.php"
}
ccm_config() { # sans la case de licence : le fichier deja choisi ne change pas
  code -d "update_ccm=1&ccm_framework=$(id ccm_framework)&ccm_model%5B$(id ccm_entity_A)%5D=saas&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
expect "reponse CAIQ de A : modifier" $EDIT_CCM "$(ccm_update A)"
expect "reponse CAIQ de B : modifier" $EDIT_CCM_B "$(ccm_update B)"
expect "reponses CAIQ : enregistrer le tableau" $EDIT_CCM \
  "$(code -d "save_answers=1&_glpi_csrf_token=$(csrf)" "$P/ccmanswer.form.php")"
expect "configuration : fichier et entites CCM" $EDIT_CCM "$(ccm_config)"
case $ROLE in
  none|reader|general)
    expect "modele fournisseur CAIQ sans le droit de creer" 403 \
      "$(code -d "create_template=1&_glpi_csrf_token=$(csrf)" "$P/ccmanswer.form.php")"
    ;;
esac
case $ROLE in
  limited|admin)
    expect "reponse CAIQ de B : fiche" "$DENY" "$(code "$P/ccmanswer.form.php?id=$(id ccm_B)")"
    ;;
esac
if [ "$ROLE" = limited ]; then
  expect "reponse CAIQ sans jeton CSRF" 403 \
    "$(code -d "update=1&id=$(id ccm_A)&comment=x" "$P/ccmanswer.form.php")"
fi
