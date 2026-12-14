# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Risques ». Profil « risques seuls » (iso-risques, entite A) : lecture
# de la seule rubrique « Risques » (et « Analyses de risques »), aucun autre droit du plugin.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que ses rubriques ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1481-droits-risques.php (cles user_risk_only et risk_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
risk_only_login() { # ouvre la session d'iso-risques dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-risques" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    risk_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil risques seuls : connexion" 0 "$(risk_only_login; echo $?)"

    # Pages de la rubrique : ouvertes.
    for p in risk.php "risk.form.php?id=$(id risk)" riskheatmap.php riskappetite.php riskindicator.php \
      "section.php?section=risk"; do
      expect "profil risques seuls : front/$p" 200 "$(code "$P/$p")"
    done
    # Autres rubriques et registres sensibles : refuses.
    for p in "control.form.php?id=$(id control)" "supplierrisk.form.php?id=$(id supplierrisk)" training.php \
      waiver.php parkvulnerability.php "businessprocess.form.php?id=$(id process_A)" config.php \
      "section.php?section=audit" "section.php?section=control" "section.php?section=suppliersecurity" \
      "section.php?section=people"; do
      expect "profil risques seuls : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu : seules celles du droit de la rubrique, et celles ouvertes a toute
    # session, s'ouvrent ; le menu ne montre que les premieres. « Mon espace » s'ouvre a toute session
    # et, avec le droit des risques, figure dans le menu : il n'est pas verifie ici.
    risk_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/risk.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r rr_url rr_risk rr_none rr_menu; do
      case $rr_url in *myspace.php*) continue ;; esac
      if [ "$rr_risk" = true ]; then
        expect "profil risques seuls : $rr_url ouverte" 200 "$(code "$BASE$rr_url")"
        [ "$rr_menu" = true ] && contains "profil risques seuls : $rr_url dans le menu" \
          "${rr_url//&/&amp;}\"" oui "$risk_menu"
      elif [ "$rr_none" = true ]; then
        expect "profil risques seuls : $rr_url ouverte a toute session" 200 "$(code "$BASE$rr_url")"
      else
        expect "profil risques seuls : $rr_url refusee" 403 "$(code "$BASE$rr_url")"
        contains "profil risques seuls : $rr_url absente du menu" "${rr_url//&/&amp;}\"" non "$risk_menu"
      fi
    done < <(jq -r '.risk_rights_pages[] | [.url, (.risk|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    expect "profil risques seuls : creer un risque" 403 \
      "$(code -d "add=1&title=Risque%20cree%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"
    expect "profil risques seuls : modifier un risque" 403 \
      "$(code -d "update=1&id=$(id risk)&title=Risque%20securite&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"
    expect "profil risques seuls : risque a la corbeille" 403 \
      "$(code -d "delete=1&id=$(id risk)&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"
    expect "profil risques seuls : supprimer un risque" 403 \
      "$(code -d "purge=1&id=$(id risk)&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"
    expect "profil risques seuls : changer la taille de la matrice" 403 \
      "$(code -d "apply=1&size=5&confirm=1&_glpi_csrf_token=$(csrf)" "$P/riskscale.php")"
    expect "profil risques seuls : modifier la configuration" 403 \
      "$(code -d "update_frameworks=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "profil risques seuls : creer une formation" 403 \
      "$(code -d "add=1&title=Formation%20creee%20securite&_glpi_csrf_token=$(csrf)" "$P/training.form.php")"

    rm -f "$JAR"
    JAR=$risk_saved_jar
    ;;
esac
