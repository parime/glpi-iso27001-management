# shellcheck shell=bash
# Issue #1273 : un KRI de source globale n'est montre qu'a qui a les droits natifs de sa source (meme
# regle que RiskIndicator::canUseSource()). Le compte iso-sensible-seul lit les registres sensibles
# mais pas les mesures : le KRI « tests d'efficacite en retard » lui est cache partout (liste, fiche,
# export), celui des « risques hors tolerance » (registre des risques, aucun droit propre) reste
# visible. Controle lance une fois, pendant le passage du lecteur (meme mot de passe de test).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader)
    KRI_JAR=$(mktemp)
    kri_get() { curl -s -c "$KRI_JAR" -b "$KRI_JAR" "$@"; }
    kri_code() { curl -s -o /dev/null -w '%{http_code}' -c "$KRI_JAR" -b "$KRI_JAR" "$@"; }
    kri_token=$(kri_get "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    kri_get -o /dev/null --data-urlencode "login_name=iso-sensible-seul" --data-urlencode "login_password=$PASSWORD" \
      --data-urlencode "_glpi_csrf_token=$kri_token" -d noAUTO=1 "$BASE/front/login.php"
    expect "registres sensibles seuls : connexion" 200 "$(kri_code "$BASE/front/central.php")"
    kri_list=$(kri_get -H 'X-Requested-With: XMLHttpRequest' "$P/riskindicator.php")
    contains "registres sensibles seuls, liste des KRI : source globale sans droit propre" \
      "KRI risques hors tolerance securite A" oui "$kri_list"
    contains "registres sensibles seuls, liste des KRI : source globale sans lecture des mesures" \
      "KRI tests en retard securite A" non "$kri_list"
    expect "registres sensibles seuls, fiche du KRI des risques hors tolerance" 200 \
      "$(kri_code "$P/riskindicator.form.php?id=$(id kri_global_risks_A)")"
    expect "registres sensibles seuls, fiche du KRI des tests en retard" 403 \
      "$(kri_code "$P/riskindicator.form.php?id=$(id kri_global_controls_A)")"
    kri_csv=$(kri_get "$BASE/front/report.dynamic.php?item_type=GlpiPlugin%5CGrcmanager%5CRiskIndicator&display_type=3&export_all=1&criteria%5B0%5D%5Bfield%5D=view&criteria%5B0%5D%5Bsearchtype%5D=contains&criteria%5B0%5D%5Bvalue%5D=securite")
    contains "registres sensibles seuls, export CSV : source globale sans droit propre" \
      "KRI risques hors tolerance securite A" oui "$kri_csv"
    contains "registres sensibles seuls, export CSV : source globale sans lecture des mesures" \
      "KRI tests en retard securite A" non "$kri_csv"
    rm -f "$KRI_JAR"
    # Le lecteur, qui lit les mesures, voit les deux.
    kris=$(body "$P/riskindicator.php")
    contains "lecteur, liste des KRI : tests en retard (mesures lues)" "KRI tests en retard securite A" oui "$kris"
    contains "lecteur, liste des KRI : risques hors tolerance" "KRI risques hors tolerance securite A" oui "$kris"
    ;;
esac
