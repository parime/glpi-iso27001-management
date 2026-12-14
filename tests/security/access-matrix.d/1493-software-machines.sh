# shellcheck shell=bash
# Issue #1493 : postes d'un logiciel surveille (front/parksoftwaremachines.php), exports CSV et PDF.
# Memes droits que les vulnerabilites du parc : refuses sans droit ; un produit inconnu n'est jamais
# liste ; l'export CSV n'est jamais une page HTML.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    expect "front/parksoftwaremachines.php : postes d'un logiciel sans droit" 403 \
      "$(code "$P/parksoftwaremachines.php?id=1")"
    expect "front/parksoftwaremachines.php : export CSV sans droit" 403 \
      "$(code "$P/parksoftwaremachines.php?id=1&export=csv")"
    ;;
  admin)
    expect "front/parksoftwaremachines.php : produit inconnu" 404 "$(code "$P/parksoftwaremachines.php?id=999999999")"
    ;;
esac
