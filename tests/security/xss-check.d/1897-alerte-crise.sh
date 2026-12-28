# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1897 : objet, message et chaine d'une alerte de crise pieges : page de l'alerte (reponse et
# suivi), alertes adressees a la personne, preparation avec le modele piege, onglet du plan, salle de
# crise et Mon espace GRC.
check "front/crisisalert.form.php (alerte piegee d'un plan)" "$P/crisisalert.form.php?id=$(xid crisisalert_plan)"
check "front/crisisalert.form.php (alerte piegee d'un exercice)" "$P/crisisalert.form.php?id=$(xid crisisalert_room)"
check "front/crisisalert.form.php (alertes adressees a la personne)" "$P/crisisalert.form.php"
check "onglet Alertes de crise du plan piege" \
  "$(tab GlpiPlugin%5CGrcmanager%5CContinuityPlan 'GlpiPlugin%5CGrcmanager%5CCrisisAlert$1' "$(xid continuityplan)")"
check "salle de crise avec une alerte piegee" "$P/crisisexercise.form.php?id=$(xid exercise)"
check "Mon espace GRC avec une alerte piegee" "$P/myspace.php"
