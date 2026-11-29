# shellcheck shell=bash
# Issue #1201 : vue personnelle des colonnes du registre des risques (setup.d/1201-display-preferences.php,
# reference externe 16 et entite 80 en plus des colonnes par defaut). Fragment charge par
# tests/security/access-matrix.sh. La liste suit la vue choisie, mais une preference d'affichage
# n'ouvre l'acces a rien : page refusee sans droit, aucun risque de l'entite B pour les profils de A.
case $ROLE in
  none|general)
    expect "front/risk.php : refusee malgre une vue personnelle" 403 "$(code "$P/risk.php")" ;;
  limited|reader)
    page=$(body "$P/risk.php")
    contains "front/risk.php : colonne de la vue personnelle (reference externe)" 'data-searchopt-id="16"' oui "$page"
    contains "front/risk.php : colonne de la vue personnelle (entite)" 'data-searchopt-id="80"' oui "$page"
    contains "front/risk.php : risque de A" 'Risque securite' oui "$page"
    contains "front/risk.php : reference externe du risque de B" 'RISQUE-SECURITE-B' non "$page"
    contains "front/risk.php : risque de B" 'Risque securite B' non "$page" ;;
esac
