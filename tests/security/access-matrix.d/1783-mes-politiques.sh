# shellcheck shell=bash
# Issue #1783 : « Mes politiques » (front/policylibrary.php et onglet des preferences), ouvert a toute
# session, en lecture seule. Le public est applique avant la recherche : iso-sans-droit ne voit que
# les politiques qui lui ont ete diffusees (setup.d/1783-mes-politiques.php), jamais la politique
# fournisseurs destinee a iso-lecteur, ni en resultat, ni en suggestion, meme en cherchant son code ;
# la politique retiree n'apparait plus.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
expect "front/policylibrary.php : ouverte a toute session" 200 "$(code "$P/policylibrary.php")"
library=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php")
supplier_search=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?search=FRN-1783")
library_tab=$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyLibrary$1' 2)
contains "Mes politiques : jamais une politique retiree" "Politique retiree 1783" non "$library"
contains "Mes politiques : jamais le brouillon" "Brouillon1555 confidentiel" non "$library"
contains "Mes politiques : politique retiree absente de l'onglet" "Politique retiree 1783" non "$library_tab"
case $ROLE in
  none)
    contains "Mes politiques sans droit : politique diffusee" "Politique brouillon securite" oui "$library"
    contains "Mes politiques sans droit : texte approuve" "Texte1555 approuve" oui "$library"
    contains "Mes politiques sans droit : onglet des preferences" "Politique brouillon securite" oui "$library_tab"
    contains "Mes politiques sans droit : politique non destinee" "Politique fournisseurs 1783" non "$library"
    contains "Mes politiques sans droit : non destinee, pas en suggestion" '<option value="FRN-1783"' non "$library"
    contains "Mes politiques sans droit : sa politique en suggestion" '<option value="PSSI-1783"' oui "$library"
    contains "Mes politiques sans droit : recherche du code d'une politique non destinee" \
      "Politique fournisseurs 1783" non "$supplier_search"
    contains "Mes politiques sans droit : aucun resultat pour ce code" 'id="grc-policylibrary-noresult"' oui \
      "$supplier_search"
    contains "Mes politiques sans droit : recherche par son code" "Politique brouillon securite" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?search=pssi-1783")"
    ;;
  reader)
    contains "Mes politiques du lecteur : politique fournisseurs diffusee" "Politique fournisseurs 1783" oui \
      "$supplier_search"
    contains "Mes politiques du lecteur : politique non destinee" "Politique brouillon securite" non "$library"
    ;;
  *)
    contains "Mes politiques : politique fournisseurs non destinee" "Politique fournisseurs 1783" non "$library"
    ;;
esac
# Lecture seule : la page ne traite aucun envoi ; un envoi sans jeton est refuse par GLPI.
expect "Mes politiques : envoi sans jeton CSRF" 403 "$(code -d "search=x" "$P/policylibrary.php")"
