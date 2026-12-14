# shellcheck shell=bash
# Issue #1494 : reprise du registre de dporegister ou de gdprropa depuis la page d'import du
# registre. Meme droit que l'import (modifier le registre RGPD) ; une source inconnue ou absente est
# refusee avec un retour a la page.
# Page : front/processingactivity.import.php (preview_legacy_register).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
legacy_preview() { # entite, source
  code -d "preview_legacy_register=1&entities_id=$1&source=$2&_glpi_csrf_token=$(csrf)" \
    "$P/processingactivity.import.php"
}
case $ROLE in
  none|general|reader)
    expect "front/processingactivity.import.php : reprise d'un autre plugin sans le droit de modifier" 403 \
      "$(legacy_preview "$(id a)" dporegister)"
    ;;
  limited)
    expect "front/processingactivity.import.php : reprise depuis une entite hors session (retour a la page)" 302 \
      "$(legacy_preview "$(id b)" dporegister)"
    expect "front/processingactivity.import.php : source inconnue (retour a la page)" 302 \
      "$(legacy_preview "$(id a)" inconnue)"
    ;;
esac
