# shellcheck shell=bash
# Issue #1873 : un catalogue OSCAL de plus de 2 Mo est analyse, un CSV de la meme taille reste refuse.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
oscal_big_analyse() { # fichier, nom envoye
  code -F analyse_custom_framework=1 -F "name=Volumineux fictif" -F "csv_file=@$1;filename=$2" \
    -F "_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|reader|admin)
    big_file=$(mktemp)
    jq -n '("Texte fictif. " * 800) as $text | {catalog: {
      uuid: "2f0a7c51-9d3e-4b6a-8c1f-5e7d9b3a1c20",
      metadata: {title: "Catalogue volumineux fictif", "last-modified": "2026-12-08T09:30:00Z", version: "1",
        "oscal-version": "1.2.3"},
      groups: [{id: "grp", title: "Groupe", controls: [range(1; 301) | {id: "big-\(.)",
        title: "Mesure \(.) {{ insert: param, big-\(.)_prm }}",
        params: [{id: "big-\(.)_prm", label: "delai \(.)"}],
        parts: [{name: "guidance", prose: $text}]}]}]}}' > "$big_file"
    if [ "$(wc -c < "$big_file")" -le 2097152 ]; then
      echo "::error::jeu de test trop petit : le catalogue OSCAL doit depasser 2 Mo"; FAIL=1
    fi
    if [ "$ROLE" != admin ]; then
      expect "front/config.php : catalogue OSCAL volumineux ($ROLE)" 403 "$(oscal_big_analyse "$big_file" big.json)"
    else
      expect "front/config.php : catalogue OSCAL de plus de 2 Mo" 302 "$(oscal_big_analyse "$big_file" big.json)"
      page=$(body "$P/config.php?tab=frameworks")
      contains "configuration : catalogue volumineux analyse" 'name="confirm_custom_framework"' oui "$page"
      contains "configuration : derniere mesure du catalogue volumineux" 'big-300' oui "$page"
      contains "configuration : parametre remplace par son libelle" 'Mesure 300 [delai 300]' oui "$page"
      contains "configuration : aucun marqueur de parametre" 'insert: param, big-' non "$page"
      expect "front/config.php : annulation du catalogue volumineux" 302 \
        "$(code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
      # Un CSV garde sa limite de 2 Mo.
      { echo 'code;title'; jq -nr '("x" * 1500) as $t | range(1; 1501) | "BIG-\(.);\($t)"'; } > "$big_file"
      expect "front/config.php : CSV de plus de 2 Mo" 302 "$(oscal_big_analyse "$big_file" big.csv)"
      page=$(body "$P/config.php?tab=frameworks")
      contains "configuration : CSV de plus de 2 Mo refuse" 'name="confirm_custom_framework"' non "$page"
    fi
    rm -f "$big_file" ;;
esac
