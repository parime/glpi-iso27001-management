# shellcheck shell=bash
# Issue #1449 : source surveillee d'une preuve et renouvellement propose (front/evidencesource.form.php).
# Envoi POST seulement ; droit de modifier l'element porteur (entite comprise) et document rattache ;
# un chemin hors du dossier des preuves est refuse sans rien creer.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
src_post() { # $1 politique, $2 document, $3 champs en plus
  code -d "itemtype=GlpiPlugin%5CGrcmanager%5CPolicy&items_id=$1&documents_id=$2&$3&_glpi_csrf_token=$(csrf)" \
    "$P/evidencesource.form.php"
}
if [ "$ROLE" = none ]; then
  expect "front/evidencesource.form.php : sans droit" 403 "$(code "$P/evidencesource.form.php")"
  expect "front/evidencesource.form.php : source d'une preuve, sans droit" 403 \
    "$(src_post "$(id policy_A)" "$(id document_A)" "save_source=1&source_type=folder&folder=preuves")"
fi
if [ "$ROLE" = reader ]; then
  expect "front/evidencesource.form.php : source d'une preuve en lecture seule" 403 \
    "$(src_post "$(id policy_A)" "$(id document_A)" "save_source=1&source_type=folder&folder=preuves")"
  expect "front/evidencesource.form.php : accepter un renouvellement en lecture seule" 403 \
    "$(src_post "$(id policy_A)" "$(id document_A)" "accept_renewal=1")"
  # Issue #2021 : import du fichier propose, memes controles.
  expect "front/evidencesource.form.php : importer un fichier en lecture seule" 403 \
    "$(src_post "$(id policy_A)" "$(id document_A)" "import_renewal=1")"
fi
if [ "$ROLE" = limited ]; then
  expect "front/evidencesource.form.php : preuve de l'entite B" 403 \
    "$(src_post "$(id policy_B)" "$(id document_B)" "save_source=1&source_type=folder&folder=preuves")"
  expect "front/evidencesource.form.php : importer un fichier de l'entite B" 403 \
    "$(src_post "$(id policy_B)" "$(id document_B)" "import_renewal=1")"
fi
if [ "$ROLE" = limited ] || [ "$ROLE" = admin ]; then
  expect "front/evidencesource.form.php : en GET" 400 "$(code "$P/evidencesource.form.php")"
  expect "front/evidencesource.form.php : document d'une autre politique" 404 \
    "$(src_post "$(id policy_A)" "$(id document_B)" "save_source=1&source_type=folder&folder=preuves")"
  expect "front/evidencesource.form.php : chemin hors du dossier des preuves refuse" 302 \
    "$(src_post "$(id policy_A)" "$(id document_A)" "save_source=1&source_type=folder&folder=..%2F..%2Fconfig")"
  contains "onglet des preuves : aucune source enregistree pour un chemin refuse" "config" non \
    "$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CEvidence$1' "$(id policy_A)" | grep -o 'name="folder"[^>]*value="[^"]*"')"
fi
