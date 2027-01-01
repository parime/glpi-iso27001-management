# shellcheck shell=bash
# Issue #2056 : nom et adresse pieges d'un lien web et d'un document absent : politiques a lire, fiche de la
# politique, puis page du document absent (code 404 voulu, donc hors de check()).
check "politiques a lire : documents sans fichier" \
  "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement$1' 2)"
check "fiche d'une politique : documents absents" "$P/policy.form.php?id=$(id policy_ack)"
page2056=$(curl -s -c "$JAR" -b "$JAR" \
  "$P/policyacknowledgement.send.php?policies_id=$(id policy_ack)&documents_id=$(id policy_missing_document)")
if grep -qF "$CANARY" <<< "$page2056" || ! grep -q 'id="grc-document-missing"' <<< "$page2056"; then
  echo "::error::document absent : charge XSS restituee ou page attendue absente"; FAIL=1
else
  echo "OK  document absent : nom piege echappe"
fi
