# shellcheck shell=bash
# Issue #1481 : controles communs des profils « une seule rubrique » de la matrice d'acces, charges
# par les fragments access-matrix.d/1481-droits-<rubrique>.sh (aucun fragment ne les recopie).
# Memes fonctions et variables que tests/security/access-matrix.sh (code, expect, contains, $JAR,
# $BASE, $IDS). Jeu de donnees : tests/security/section-only-profile.php.

section_only_login() { # <compte> : ouvre sa session dans $JAR ; 0 si elle est ouverte
  local attempt token
  for attempt in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -d noAUTO=1 --data-urlencode "login_name=$1" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep "$attempt"
  done
  return 1
}

# <libelle> <cle des pages dans $IDS> <page de la rubrique dont le menu est lu> : chaque page des
# rubriques de menu s'ouvre (et figure au menu) si le profil l'ouvre, s'ouvre si elle est ouverte a
# toute session, sinon est refusee (403) et absente du menu. « Mon espace » s'ouvre a toute session
# et n'est pas verifie ici.
section_only_menu_pages() {
  local label=$1 key=$2 menu url open none in_menu
  menu=$(curl -s -c "$JAR" -b "$JAR" "$3" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
  while IFS=$'\t' read -r url open none in_menu; do
    case $url in *myspace.php*) continue ;; esac
    if [ "$open" = true ]; then
      expect "$label : $url ouverte" 200 "$(code "$BASE$url")"
      if [ "$in_menu" = true ]; then
        contains "$label : $url dans le menu" "${url//&/&amp;}\"" oui "$menu"
      fi
    elif [ "$none" = true ]; then
      expect "$label : $url ouverte a toute session" 200 "$(code "$BASE$url")"
    else
      expect "$label : $url refusee" 403 "$(code "$BASE$url")"
      contains "$label : $url absente du menu" "${url//&/&amp;}\"" non "$menu"
    fi
  done < <(jq -r ".$key[] | [.url, (.open|tostring), (.none|tostring), (.menu|tostring)] | @tsv" <<< "$IDS")
}
