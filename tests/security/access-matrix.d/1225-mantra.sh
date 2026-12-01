# shellcheck shell=bash
# Issue #1225 : sensibilisation lue dans Mantra (Personnes et sensibilisation > Sensibilisation
# (Mantra)). Page lisible avec le droit du plugin ; les personnes a accompagner exigent aussi le droit
# des registres sensibles et restent dans les entites de la session ; synchroniser exige de modifier
# le plugin et un jeton CSRF. Onglet de la fiche utilisateur pour le super-admin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/mantra.php
case $ROLE in
  none|reader)
    expect "front/mantra.php : synchroniser sans droit de modifier" 403 \
      "$(code -d "sync_mantra=1&_glpi_csrf_token=$(csrf)" "$P/mantra.php")"
    ;;
esac
case $ROLE in
  reader)
    page=$(body "$P/mantra.php")
    contains "front/mantra.php : personne de A a accompagner" 'Collaborateur securite A' oui "$page"
    contains "front/mantra.php : rien de B" 'Collaborateur securite B' non "$page"
    ;;
  general)
    page=$(body "$P/mantra.php")
    contains "front/mantra.php : synthese visible avec le droit du plugin" 'id="grc-mantra-summary"' oui "$page"
    contains "front/mantra.php : aucun nom sans le droit des registres sensibles" 'Collaborateur securite A' non "$page"
    ;;
  limited)
    page=$(body "$P/mantra.php")
    contains "front/mantra.php : personne de B absente" 'Collaborateur securite B' non "$page"
    ;;
  admin)
    page=$(body "$P/mantra.php")
    contains "front/mantra.php : cadre de synchronisation" 'id="grc-mantra-sync"' oui "$page"
    contains "front/mantra.php : personnes de A et de B" 'Collaborateur securite B' oui "$page"
    expect "front/mantra.php : synchroniser sans jeton CSRF" 403 "$(code -d "sync_mantra=1" "$P/mantra.php")"
    contains "onglet Sensibilisation (Mantra) de la fiche utilisateur" 'id="grc-mantra-user"' oui \
      "$(tab User 'GlpiPlugin%5CGrcmanager%5CMantraAwareness$1' "$(id collab_A)")"
    ;;
esac
