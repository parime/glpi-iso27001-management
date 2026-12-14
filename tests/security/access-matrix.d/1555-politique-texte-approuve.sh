# shellcheck shell=bash
# Issue #1555 : « Politiques a lire » (preferences, ouvert sans droit sur le plugin) montre le texte
# fige a la derniere approbation. iso-sans-droit est membre de la campagne ouverte de la version 1.0
# de « Politique brouillon securite », repassee en brouillon 2.0 avec un autre texte
# (setup.d/1555-politique-texte-approuve.php) : il voit le texte approuve, jamais le brouillon.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    draft_mine=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyAcknowledgement$1' 2)
    contains "politiques a lire sans droit : politique en attente affichee" "Politique brouillon securite" oui \
      "$draft_mine"
    contains "politiques a lire sans droit : texte approuve" "Texte1555 approuve" oui "$draft_mine"
    contains "politiques a lire sans droit : brouillon cache" "Brouillon1555 confidentiel" non "$draft_mine"
    ;;
esac
