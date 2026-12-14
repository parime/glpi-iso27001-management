# shellcheck shell=bash
# Issue #1550 : ecarts de conformite du personnel dans la revue des acces. La ligne de
# iso-compte-conformite, confiee a iso-sans-droit, porte un ecart de formation et un ecart de prise
# de connaissance des politiques (setup.d/1550-conformite-revue-acces.php).
# - sans droit (iso-sans-droit, relecteur) : la ligne est dans « Mes revues d'acces », sans le titre
#   de la formation ni celui de la politique ;
# - super-admin : l'onglet des comptes de la campagne montre les deux titres.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    compliance_mine=$(curl -s -c "$JAR" -b "$JAR" "$P/accessreview.mine.php")
    contains "revue des acces sans droit : ligne du relecteur affichee" "Revue conformite securite" oui "$compliance_mine"
    contains "revue des acces sans droit : titre de formation cache" "Formation1550 confidentielle" non "$compliance_mine"
    contains "revue des acces sans droit : titre de politique cache" "Politique1550 confidentielle" non "$compliance_mine"
    ;;
  admin)
    compliance_tab=$(tab 'GlpiPlugin%5CGrcmanager%5CAccessReview' 'GlpiPlugin%5CGrcmanager%5CAccessReview$1' "$(id compliance_campaign)")
    contains "revue des acces super-admin : titre de formation" "Formation1550 confidentielle" oui "$compliance_tab"
    contains "revue des acces super-admin : titre de politique" "Politique1550 confidentielle" oui "$compliance_tab"
    ;;
esac
