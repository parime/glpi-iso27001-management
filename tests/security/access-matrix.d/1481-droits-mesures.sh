# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Mesures de securite (SoA) ». Profil « mesures seules »
# (iso-mesures, entite A) : lecture des mesures, de la SoA, des tests et blocages, des derogations,
# des preuves des mesures et du registre DORA, aucun autre droit du plugin.
# - les pages des mesures s'ouvrent, celles des autres rubriques sont refusees (403) ;
# - chaque page des rubriques de menu suit control_rights_pages (setup.d/1481-droits-mesures.php) ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
controls_session() { # ouvre dans $JAR la session du compte iso-mesures ; 0 si elle est ouverte
  local attempt csrf_login
  for attempt in 1 2 3; do
    rm -f "$JAR"
    csrf_login=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -d noAUTO=1 --data-urlencode "login_name=iso-mesures" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$csrf_login" \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep "$attempt"
  done
  return 1
}

if [ "$ROLE" = reader ]; then
  controls_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil mesures seules : connexion" 0 "$(controls_session; echo $?)"

  for p in control.php "control.form.php?id=$(id control)" controltest.php controlblocker.php soascoping.php \
    waiver.php evidence.php coveragerule.php "section.php?section=control"; do
    expect "profil mesures seules : front/$p" 200 "$(code "$P/$p")"
  done
  for p in risk.php audit.php policy.php nonconformity.php training.php config.php \
    "audit.form.php?id=$(id audit)" "section.php?section=audit" "section.php?section=policy" \
    "section.php?section=improvement"; do
    expect "profil mesures seules : front/$p refusee" 403 "$(code "$P/$p")"
  done

  controls_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/control.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
  while IFS=$'\t' read -r cm_url cm_control cm_none cm_menu; do
    case $cm_url in *myspace.php*) continue ;; esac
    if [ "$cm_control" = true ]; then
      expect "profil mesures seules : $cm_url ouverte" 200 "$(code "$BASE$cm_url")"
      if [ "$cm_menu" = true ]; then
        contains "profil mesures seules : $cm_url dans le menu" "${cm_url//&/&amp;}\"" oui "$controls_menu"
      fi
    elif [ "$cm_none" = true ]; then
      expect "profil mesures seules : $cm_url ouverte a toute session" 200 "$(code "$BASE$cm_url")"
    else
      expect "profil mesures seules : $cm_url refusee" 403 "$(code "$BASE$cm_url")"
      contains "profil mesures seules : $cm_url absente du menu" "${cm_url//&/&amp;}\"" non "$controls_menu"
    fi
  done < <(jq -r '.control_rights_pages[] | [.url, (.control|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

  expect "profil mesures seules : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"
  expect "profil mesures seules : creer une derogation" 403 \
    "$(code -d "add=1&name=Derogation%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/waiver.form.php")"
  expect "profil mesures seules : creer une regle de couverture" 403 \
    "$(code -d "add=1&name=Regle%20securite&_glpi_csrf_token=$(csrf)" "$P/coveragerule.form.php")"
  expect "profil mesures seules : creer un audit" 403 \
    "$(code -d "add=1&title=Audit%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"

  rm -f "$JAR"
  JAR=$controls_reader_jar
fi
