# shellcheck shell=bash
# Issue #1494 : import d'un registre au format du modele de la CNIL. La page d'import (envoi,
# apercu, application) demande le droit de modifier le registre RGPD ; la lecture seule ne suffit
# pas.
# Page : front/processingactivity.import.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none|general|reader)
    expect "front/processingactivity.import.php : sans le droit de modifier le registre" 403 \
      "$(code "$P/processingactivity.import.php")"
    expect "front/processingactivity.import.php : application refusee sans le droit de modifier" 403 \
      "$(code -d "apply_cnil_register=1&_glpi_csrf_token=$(csrf)" "$P/processingactivity.import.php")"
    ;;
  limited)
    expect "front/processingactivity.import.php : gestionnaire" 200 \
      "$(code "$P/processingactivity.import.php")"
    ;;
  admin)
    expect "front/processingactivity.import.php : super-admin" 200 \
      "$(code "$P/processingactivity.import.php")"
    ;;
esac
