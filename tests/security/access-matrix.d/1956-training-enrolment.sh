# shellcheck shell=bash
# Issue #1956 : rappel des formations en attente sur l'accueil. Chacun ne voit que ses propres
# inscriptions : iso-sans-droit, sans droit sur le plugin, voit la session de son cycle ; aucun autre
# profil ne voit la sienne, super-admin compris.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
own_reminder=non; [ "$ROLE" = none ] && own_reminder=oui
home_page=$(tab Central 'Central$1' 0)
contains "accueil : sa formation en attente" "Formation banque securite" $own_reminder "$home_page"
[ "$ROLE" = none ] && contains "accueil : aucun lien vers la fiche d'une formation" "training.form.php" non "$home_page"
