# shellcheck shell=bash
# Annulation d'un import du registre des risques : imports de l'entite A seulement pour qui n'a pas B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
P=${P:-$BASE/plugins/grcmanager/front}
import_undo() { # identifiant de l'import, avec le jeton CSRF
  code -d "undo_import=$1&_glpi_csrf_token=$(csrf)" "$P/riskimport.php"
}
case $ROLE in
  none)
    expect "front/riskimport.php : annuler l'import de A sans droit" 403 "$(import_undo "$(id importjournal_A)")" ;;
  reader)
    IMPORT_PAGE="$(body "$P/riskimport.php")"
    contains "derniers imports : fichier de A" "registre-importe-A.csv" oui "$IMPORT_PAGE"
    contains "derniers imports : fichier de B (autre entite)" "registre-importe-B.csv" non "$IMPORT_PAGE"
    expect "front/riskimport.php : import de B (autre entite)" 403 \
      "$(code "$P/riskimport.php?undo=$(id importjournal_B)")"
    expect "front/riskimport.php : annuler l'import de B (autre entite)" 403 "$(import_undo "$(id importjournal_B)")" ;;
  admin)
    expect "front/riskimport.php : import de B" 200 "$(code "$P/riskimport.php?undo=$(id importjournal_B)")"
    expect "front/riskimport.php : import inconnu" 403 "$(import_undo 999999999)" ;;
esac
expect "front/riskimport.php : annuler un import sans jeton CSRF" 403 \
  "$(code -d "undo_import=$(id importjournal_A)" "$P/riskimport.php")"
