# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1494 : traitement piege (sous-finalites, documentation des transferts) sur sa fiche, et
# cadre des acteurs du registre (onglet Personnes de la configuration).
check "front/processingactivity.form.php (champs du modele CNIL pieges)" \
  "$P/processingactivity.form.php?id=$(xid processing)"
check "front/config.php?tab=people (acteurs du registre pieges)" \
  "$P/config.php?tab=people"
