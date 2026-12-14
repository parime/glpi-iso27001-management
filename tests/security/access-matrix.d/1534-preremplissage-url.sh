# shellcheck shell=bash
# Issue #1534 : un formulaire de creation ne reprend pas un fournisseur d'une autre entite recu dans
# l'URL. Le fournisseur de B (setup.d/1445-supplier-report.php) ne doit jamais apparaitre pour les
# profils limites a A. Le super-admin n'est pas controle ici : son entite active ne garantit pas que
# le fournisseur de B soit prerempli (le cas positif est couvert par FormPresetFromUrlTest).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$IS_ADMIN" = non ]; then
  cq_new=$(curl -s -c "$JAR" -b "$JAR" \
    "$P/customerquestionnaire.form.php?customer_type=supplier&suppliers_id=$(id supplier_report_B)")
  contains "questionnaire client : fournisseur de B prerempli depuis l'URL" "Fournisseur signalement B" non "$cq_new"
  sr_new=$(curl -s -c "$JAR" -b "$JAR" "$P/supplierrisk.form.php?suppliers_id=$(id supplier_report_B)")
  contains "evaluation fournisseur : fournisseur de B prerempli depuis l'URL" "Fournisseur signalement B" non "$sr_new"
fi
