# shellcheck shell=bash
# Issue #1184 : KRI alimentes par une recherche enregistree et rapport au comite des risques.
# Un KRI de recherche ne fuit rien : il n'est montre (fiche, liste, rapport au comite) qu'a qui peut
# utiliser la recherche (la sienne ou une publique visible), lit en entier le type d'objet et voit
# tout le perimetre. Recherche privee de glpi, recherche sur les tickets (non lus par le lecteur),
# recherche publique (lue par le lecteur, qui a le droit des recherches publiques, pas par le
# gestionnaire, qui ne l'a pas). Choisir la recherche privee d'un autre est refuse.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/riskcommitteereport.php
kri_page() { code "$P/riskindicator.form.php?id=$(id "$1")"; }
case $ROLE in
  none|general)
    expect "KRI de recherche publique de A : sans le droit des registres sensibles" 403 "$(kri_page kri_search_public_A)"
    if [ "$ROLE" = general ]; then
      expect "front/riskcommitteereport.php : sans le droit des registres sensibles" 403 \
        "$(code "$P/riskcommitteereport.php")"
    fi
    ;;
  reader)
    expect "KRI de recherche publique de A : lisible (recherche publique, ordinateurs lus)" 200 "$(kri_page kri_search_public_A)"
    contains "KRI de recherche publique de A : valeur limitee au perimetre de A" \
      "form-control-plaintext\">$(id kri_search_public_A_value).00 " oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CRiskIndicator' 'GlpiPlugin%5CGrcmanager%5CRiskIndicator%24main' "$(id kri_search_public_A)")"
    expect "KRI de recherche privee d'un autre utilisateur : refuse" 403 "$(kri_page kri_search_private_A)"
    expect "KRI de recherche sur les tickets, non lus : refuse" 403 "$(kri_page kri_search_ticket_A)"
    expect "KRI de recherche publique de B : refuse" 403 "$(kri_page kri_search_public_B)"
    kris=$(body "$P/riskindicator.php")
    contains "liste des KRI : recherche publique de A" "KRI recherche publique securite A" oui "$kris"
    contains "liste des KRI : recherche privee d'un autre" "KRI recherche privee securite A" non "$kris"
    contains "liste des KRI : recherche sur les tickets" "KRI recherche tickets securite A" non "$kris"
    report=$(body "$P/riskcommitteereport.php")
    contains "rapport au comite : KRI de recherche publique" "KRI recherche publique securite A" oui "$report"
    contains "rapport au comite : KRI de recherche privee d'un autre" "KRI recherche privee securite A" non "$report"
    contains "rapport au comite : KRI de recherche sur les tickets" "KRI recherche tickets securite A" non "$report"
    contains "rapport au comite : KRI de B" "KRI recherche publique securite B" non "$report"
    expect "rapport au comite : export PDF" 200 "$(code "$P/riskcommitteereport.php?pdf=1")"
    expect "KRI de recherche publique de A : relever en lecture seule" 403 \
      "$(code -d "measure=1&id=$(id kri_search_public_A)&_glpi_csrf_token=$(csrf)" "$P/riskindicator.form.php")"
    ;;
  limited)
    # Le gestionnaire n'a pas le droit des recherches publiques : meme la recherche publique lui est refusee.
    expect "KRI de recherche publique de A : sans le droit des recherches publiques" 403 "$(kri_page kri_search_public_A)"
    expect "KRI de recherche privee d'un autre utilisateur : refuse" 403 "$(kri_page kri_search_private_A)"
    expect "KRI de recherche privee : relever refuse" 403 \
      "$(code -d "measure=1&id=$(id kri_search_private_A)&_glpi_csrf_token=$(csrf)" "$P/riskindicator.form.php")"
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' \
      -d "add=1&name=KRI%20vole%20securite&entities_id=$(id a)&source=saved_search&savedsearches_id=$(id savedsearch_private)&_glpi_csrf_token=$(csrf)" \
      "$P/riskindicator.form.php"
    contains "KRI sur la recherche privee d'un autre : non cree" "KRI vole securite" non "$(body "$P/riskindicator.php")"
    report=$(body "$P/riskcommitteereport.php")
    expect "rapport au comite : ouvert au gestionnaire" 200 "$(code "$P/riskcommitteereport.php")"
    contains "rapport au comite : aucun KRI de recherche lisible" "KRI recherche p" non "$report"
    ;;
  admin)
    expect "KRI de recherche privee de glpi : lisible par son proprietaire" 200 "$(kri_page kri_search_private_A)"
    expect "KRI de recherche : sans jeton CSRF" 403 \
      "$(code -d "measure=1&id=$(id kri_search_public_A)" "$P/riskindicator.form.php")"
    expect "KRI de recherche : relever par la personne qui mesure" 302 \
      "$(code -d "measure=1&id=$(id kri_search_public_A)&_glpi_csrf_token=$(csrf)" "$P/riskindicator.form.php")"
    expect "rapport au comite : export PDF" 200 "$(code "$P/riskcommitteereport.php?pdf=1")"
    ;;
esac
