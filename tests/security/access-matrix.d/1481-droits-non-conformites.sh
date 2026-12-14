# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Non-conformites et amelioration ». Profil « amelioration seule »
# (iso-amelioration, entite A) : lecture des seules non-conformites, objectifs, revues de direction et
# stock d'ecarts, aucun autre droit du plugin.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que ses rubriques ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1481-droits-non-conformites.php (cles user_improvement_only et
# improvement_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
improvement_only_login() { # ouvre la session d'iso-amelioration dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-amelioration" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    improvement_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil amelioration seule : connexion" 0 "$(improvement_only_login; echo $?)"

    # Pages de la rubrique : ouvertes.
    for p in nonconformity.php objective.php managementreview.php "managementreview.form.php?id=$(id mreview)" \
      gapstock.php "section.php?section=improvement"; do
      expect "profil amelioration seule : front/$p" 200 "$(code "$P/$p")"
    done
    # Autres rubriques et registres sensibles : refuses.
    for p in "control.form.php?id=$(id control)" "risk.form.php?id=$(id risk)" "audit.form.php?id=$(id audit)" \
      audit.php training.php risk.php "supplierrisk.form.php?id=$(id supplierrisk)" policy.php config.php \
      "section.php?section=control" "section.php?section=audit" "section.php?section=people"; do
      expect "profil amelioration seule : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu : seules celles du droit de la rubrique, et celles ouvertes a toute
    # session, s'ouvrent ; le menu ne montre que les premieres. « Mon espace » s'ouvre a toute session
    # et, avec le droit de la rubrique, figure dans le menu : il n'est pas verifie ici.
    improvement_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/nonconformity.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r ir_url ir_improvement ir_none ir_menu; do
      case $ir_url in *myspace.php*) continue ;; esac
      if [ "$ir_improvement" = true ]; then
        expect "profil amelioration seule : $ir_url ouverte" 200 "$(code "$BASE$ir_url")"
        [ "$ir_menu" = true ] && contains "profil amelioration seule : $ir_url dans le menu" \
          "${ir_url//&/&amp;}\"" oui "$improvement_menu"
      elif [ "$ir_none" = true ]; then
        expect "profil amelioration seule : $ir_url ouverte a toute session" 200 "$(code "$BASE$ir_url")"
      else
        expect "profil amelioration seule : $ir_url refusee" 403 "$(code "$BASE$ir_url")"
        contains "profil amelioration seule : $ir_url absente du menu" "${ir_url//&/&amp;}\"" non "$improvement_menu"
      fi
    done < <(jq -r '.improvement_rights_pages[] | [.url, (.improvement|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    expect "profil amelioration seule : creer une non-conformite" 403 \
      "$(code -d "add=1&title=NC%20creee%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/nonconformity.form.php")"
    expect "profil amelioration seule : modifier une revue de direction" 403 \
      "$(code -d "update=1&id=$(id mreview)&title=Revue%20securite&_glpi_csrf_token=$(csrf)" "$P/managementreview.form.php")"
    expect "profil amelioration seule : supprimer une revue de direction" 403 \
      "$(code -d "purge=1&id=$(id mreview)&_glpi_csrf_token=$(csrf)" "$P/managementreview.form.php")"
    expect "profil amelioration seule : creer un objectif" 403 \
      "$(code -d "add=1&title=Objectif%20securite&_glpi_csrf_token=$(csrf)" "$P/objective.form.php")"
    expect "profil amelioration seule : archiver le stock d'ecarts" 403 \
      "$(code -d "archive_gap_stock=1&_glpi_csrf_token=$(csrf)" "$P/gapstock.php")"
    expect "profil amelioration seule : creer un audit" 403 \
      "$(code -d "add=1&title=Audit%20cree%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"

    rm -f "$JAR"
    JAR=$improvement_saved_jar
    ;;
esac
