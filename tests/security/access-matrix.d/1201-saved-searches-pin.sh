# shellcheck shell=bash
# Issue #1201 (point 2) : le bouton « Epingler ce panneau » des recherches enregistrees du registre
# des risques lit l'itemtype complet (barres obliques inverses comprises) dans un attribut de donnees
# de la page du plugin ; le script du coeur l'ampute et le serveur refuse alors d'epingler.
# Fragment charge par tests/security/access-matrix.sh : la page est refusee sans droit, et le
# marquage est present pour qui peut lire le registre.
case $ROLE in
  none|general)
    expect "front/risk.php : refusee (epinglage)" 403 "$(code "$P/risk.php")" ;;
  limited|reader|admin)
    page=$(body "$P/risk.php")
    contains "front/risk.php : itemtype complet pour le bouton Epingler" 'data-grc-saved-searches data-itemtype="GlpiPlugin\Grcmanager\Risk"' oui "$page"
    contains "front/risk.php : bouton Epingler du panneau" 'pin-saved-searches-panel' oui "$page" ;;
esac
