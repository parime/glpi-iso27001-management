# shellcheck shell=bash
# Issue #1198 : liste des actions de traitement des risques (ouverte par le chiffre « actions en
# retard » du tableau de bord et du rapport au comite). Registre sensible : refusee sans son droit ;
# le lecteur de A ne voit que les actions de A, et une action ouvre la fiche de son risque si elle
# est visible.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/risktreatmentaction.php
case $ROLE in
  reader)
    actions=$(body "$P/risktreatmentaction.php")
    contains "liste des actions de traitement : action de A" "Traitement par projet securite A" oui "$actions"
    contains "liste des actions de traitement : action de B" "Traitement par projet securite B" non "$actions"
    contains "liste des actions de traitement : pas de bouton d'ajout" "risktreatmentaction.form.php\"" non "$actions"
    expect "action de traitement de A : mene a la fiche de son risque" 302 \
      "$(code "$P/risktreatmentaction.form.php?id=$(id project_1200_A_action)")"
    expect "action de traitement de B : refusee" 403 \
      "$(code "$P/risktreatmentaction.form.php?id=$(id project_1200_B_action)")"
    contains "tableau de bord, appetence : liste de la tolerance depassee" "grc-risks-above-appetite" oui \
      "$(body "$P/riskappetite.php?position=above_tolerance")"
    ;;
esac
