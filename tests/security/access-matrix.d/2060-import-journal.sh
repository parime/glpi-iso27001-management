# shellcheck shell=bash
# Annulation d'un import : page commune, un import par type et par entite. Entite A seulement pour qui n'a pas B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
P=${P:-$BASE/plugins/grcmanager/front}
UNDO="$P/importjournal.form.php"
import_undo() { # identifiant de l'import, avec le jeton CSRF
  code -d "undo_import=$1&_glpi_csrf_token=$(csrf)" "$UNDO"
}
for KIND in "" soa_ framework_ edr_ sbom_; do
  case $ROLE in
    none)
      expect "front/importjournal.form.php : import ${KIND}A sans droit" 403 "$(code "$UNDO?id=$(id "importjournal_${KIND}A")")"
      expect "front/importjournal.form.php : annuler ${KIND}A sans droit" 403 "$(import_undo "$(id "importjournal_${KIND}A")")" ;;
    reader)
      expect "front/importjournal.form.php : import ${KIND}A" 200 "$(code "$UNDO?id=$(id "importjournal_${KIND}A")")"
      expect "front/importjournal.form.php : import ${KIND}B (autre entite)" 403 \
        "$(code "$UNDO?id=$(id "importjournal_${KIND}B")")"
      expect "front/importjournal.form.php : annuler ${KIND}B (autre entite)" 403 \
        "$(import_undo "$(id "importjournal_${KIND}B")")" ;;
    admin)
      expect "front/importjournal.form.php : import ${KIND}B" 200 "$(code "$UNDO?id=$(id "importjournal_${KIND}B")")" ;;
  esac
done
case $ROLE in
  reader)
    IMPORT_PAGE="$(body "$P/riskimport.php")"
    contains "derniers imports : fichier de A" "registre-importe-A.csv" oui "$IMPORT_PAGE"
    contains "derniers imports : fichier de B (autre entite)" "registre-importe-B.csv" non "$IMPORT_PAGE"
    contains "annulation en lecture seule : aucun bouton" 'name="undo_import"' non \
      "$(body "$UNDO?id=$(id importjournal_A)")" ;;
  admin)
    expect "front/importjournal.form.php : import inconnu" 403 "$(import_undo 999999999)" ;;
esac
expect "front/importjournal.form.php : annuler un import sans jeton CSRF" 403 \
  "$(code -d "undo_import=$(id importjournal_A)" "$UNDO")"
