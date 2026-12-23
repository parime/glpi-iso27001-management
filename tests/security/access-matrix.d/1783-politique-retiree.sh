# shellcheck shell=bash
# Issue #1783 : complements de « Mes politiques » (setup.d/1783-mes-politiques.php et
# setup.d/1783-politique-retiree.php).
# - une politique retiree n'est plus remise a son public : iso-sans-droit, destinataire de
#   « Politique retiree 1783 », ne telecharge plus son annexe et n'en voit plus le texte ;
# - le droit de gestion n'ouvre pas la bibliotheque d'un autre : gestionnaire limite et super-admin ne
#   voient pas « Politique brouillon securite », recue par iso-sans-droit ;
# - un parametre de recherche en tableau est ignore sans erreur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
expect "Mes politiques : recherche en tableau ignoree" 200 "$(code "$P/policylibrary.php?search%5B%5D=x")"
withdrawn_url="$P/policyacknowledgement.send.php?policies_id=$(id library_withdrawn_policy)"
withdrawn_url="$withdrawn_url&documents_id=$(id withdrawn_policy_document)"
expect "politique retiree : annexe refusee" 403 "$(code "$withdrawn_url")"
case $ROLE in
  none)
    to_read=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement$1' 2)
    contains "politiques a lire sans droit : texte d'une politique retiree" "Texte1783 OLD-1783" non "$to_read"
    contains "politiques a lire sans droit : annexe d'une politique retiree" "Annexe1783 retiree" non "$to_read"
    ;;
  limited|admin)
    library=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php")
    contains "Mes politiques : politique recue par un autre" "Politique brouillon securite" non "$library"
    contains "Mes politiques : recherche du code d'une politique recue par un autre" "Politique brouillon securite" \
      non "$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?search=PSSI-1783")"
    contains "Mes politiques : texte d'une politique recue par un autre" "Texte1555 approuve" non "$library"
    ;;
esac
