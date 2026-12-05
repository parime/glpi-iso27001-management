# shellcheck shell=bash
# Issue #1269 : comptes des plateformes de conteneurs figes dans les campagnes de revue des acces ;
# compte de la campagne de A seulement, aucune decision sans droit de mise a jour sur la campagne.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
arcont_tab() {
  tab 'GlpiPlugin%5CGrcmanager%5CAccessReview' 'GlpiPlugin%5CGrcmanager%5CAccessReviewContainerAccount$1' "$(id "campaign_$1")"
}
if [ "$ROLE" = none ]; then
  contains "onglet comptes des conteneurs sans droit : rien" "Revue conteneurs securite A" non "$(arcont_tab A)"
  expect "front/accessreviewcontaineraccount.php sans droit" "$DENY" \
    "$(code -d "decide=keep&line_id=$(id container_review_A)&_glpi_csrf_token=$(csrf)" "$P/accessreviewcontaineraccount.php")"
  expect "front/accessreviewcontaineraccount.php sans droit, en GET" 403 "$(code "$P/accessreviewcontaineraccount.php")"
fi
if [ "$ROLE" = reader ]; then
  contains "onglet comptes des conteneurs : compte de A" "Revue conteneurs securite A" oui "$(arcont_tab A)"
  expect "front/accessreviewcontaineraccount.php : decider en lecture seule" 403 \
    "$(code -d "decide=keep&line_id=$(id container_review_A)&_glpi_csrf_token=$(csrf)" "$P/accessreviewcontaineraccount.php")"
  expect "front/accessreviewcontaineraccount.php : figer en lecture seule" 403 \
    "$(code -d "snapshot=1&campaign_id=$(id campaign_A)&_glpi_csrf_token=$(csrf)" "$P/accessreviewcontaineraccount.php")"
fi
if [ "$ROLE" = limited ]; then
  contains "onglet comptes des conteneurs : rien de B" "Revue conteneurs securite B" non "$(arcont_tab B)"
  expect "front/accessreviewcontaineraccount.php : decider sur la campagne de B" 403 \
    "$(code -d "decide=keep&line_id=$(id container_review_B)&_glpi_csrf_token=$(csrf)" "$P/accessreviewcontaineraccount.php")"
  expect "front/accessreviewcontaineraccount.php : sans jeton CSRF" 403 \
    "$(code -d "decide=keep&line_id=$(id container_review_A)" "$P/accessreviewcontaineraccount.php")"
fi
