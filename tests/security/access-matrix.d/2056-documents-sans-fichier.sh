# shellcheck shell=bash
# Issue #2056 : document qui est un lien web, et document dont le fichier manque (setup.d/2056). Les droits
# passent avant l'etat : hors du public de la politique, la reponse est la meme (403) que le fichier existe ou
# non. Le lecteur est envoye a l'adresse du lien, ou voit une page du plugin qui explique quoi faire.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
send2056="$P/policyacknowledgement.send.php"
link2056="documents_id=$(id policy_link_document)"
gone2056="documents_id=$(id policy_missing_document)"
target2056() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -c "$JAR" -b "$JAR" "$1"; }
case $ROLE in
  admin) own2056="policies_id=$(id policy_ack)" ;;
  none)  own2056="policies_id=$(id draft_policy)" ;;
  *)     own2056= ;;
esac
if [ -n "$own2056" ]; then
  mine2056=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement$1' 2)
  contains "politiques a lire : hote du lien web affiche" "politiques.exemple.test" oui "$mine2056"
  contains "politiques a lire : document absent signale" "Fichier2056 absent" oui "$mine2056"
  contains "politiques a lire : aucune adresse du document absent" "$gone2056" non "$mine2056"
  expect "lien web d'une politique : envoi a son adresse" "302 https://politiques.exemple.test/2056" \
    "$(target2056 "$send2056?$own2056&$link2056")"
  expect "document absent d'une politique" 404 "$(code "$send2056?$own2056&$gone2056")"
  page2056=$(curl -s -c "$JAR" -b "$JAR" "$send2056?$own2056&$gone2056")
  contains "document absent : page du plugin" 'id="grc-document-missing"' oui "$page2056"
  contains "document absent : aucun detail technique" "NotFoundHttpException" non "$page2056"
fi
case $ROLE in
  reader|general|limited)
    expect "lien web d'une politique, hors du public" 403 \
      "$(code "$send2056?policies_id=$(id policy_ack)&$link2056")"
    expect "document absent d'une politique, hors du public" 403 \
      "$(code "$send2056?policies_id=$(id policy_ack)&$gone2056")"
    ;;
esac
# Ouverture generale : memes droits que front/document.send.php, et 403 pour un document inexistant.
if [ "$ROLE" = none ]; then
  expect "front/document.open.php : lien web sans droit" 403 "$(code "$P/document.open.php?docid=$(id policy_link_document)")"
  expect "front/document.open.php : document absent sans droit" 403 \
    "$(code "$P/document.open.php?docid=$(id policy_missing_document)")"
fi
if [ "$ROLE" = admin ]; then
  expect "front/document.open.php : lien web" "302 https://politiques.exemple.test/2056" \
    "$(target2056 "$P/document.open.php?docid=$(id policy_link_document)")"
  expect "front/document.open.php : document absent" 404 \
    "$(code "$P/document.open.php?docid=$(id policy_missing_document)")"
  contains "fiche de la politique : document absent signale au gestionnaire" 'id="grc-policy-missing-documents"' oui \
    "$(body "$P/policy.form.php?id=$(id policy_ack)")$(tab GlpiPlugin%5CGrcmanager%5CPolicy 'GlpiPlugin%5CGrcmanager%5CPolicy$main' "$(id policy_ack)")"
fi
expect "front/document.open.php : document inexistant" 403 "$(code "$P/document.open.php?docid=999999999")"
