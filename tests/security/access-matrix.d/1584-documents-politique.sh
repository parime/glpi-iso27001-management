# shellcheck shell=bash
# Issue #1584 : « Politiques a lire » ne remet que les documents destines au lecteur. iso-sans-droit
# est membre de la campagne ouverte de « Politique brouillon securite », qui porte une annexe de
# lecture et une preuve declaree (setup.d/1584-documents-politique.php) : il voit et telecharge
# l'annexe, jamais la preuve.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    docs_mine=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement$1' 2)
    contains "politiques a lire sans droit : annexe remise" "Annexe1584 lecteur" oui "$docs_mine"
    contains "politiques a lire sans droit : preuve non remise" "Preuve1584 reservee" non "$docs_mine"
    proof_url="$P/policyacknowledgement.send.php?policies_id=$(id draft_policy)"
    proof_url="$proof_url&documents_id=$(id policy_proof_document)"
    expect "politiques a lire sans droit : telechargement de la preuve refuse" 403 "$(code "$proof_url")"
    ;;
esac
