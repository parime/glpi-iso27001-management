# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Politiques et procedures ». Profil « politiques seules »
# (iso-politiques, entite A) : lecture des seules politiques, modeles, procedures d'exploitation et
# applications approuvees, aucun autre droit du plugin.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que ses rubriques ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1481-droits-politiques.php (cles user_policy_only et policy_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
policy_only_login() { # ouvre la session d'iso-politiques dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-politiques" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    policy_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil politiques seules : connexion" 0 "$(policy_only_login; echo $?)"

    # Pages de la rubrique : ouvertes.
    for p in policy.php policytemplate.php operatingprocedure.php approvedapplication.php \
      "section.php?section=policy"; do
      expect "profil politiques seules : front/$p" 200 "$(code "$P/$p")"
    done
    # Autres rubriques et registres sensibles : refuses.
    for p in "control.form.php?id=$(id control)" "risk.form.php?id=$(id risk)" "audit.form.php?id=$(id audit)" \
      nonconformity.php training.php risk.php "supplierrisk.form.php?id=$(id supplierrisk)" config.php \
      "section.php?section=control" "section.php?section=improvement" "section.php?section=people"; do
      expect "profil politiques seules : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu : seules celles du droit de la rubrique, et celles ouvertes a toute
    # session, s'ouvrent ; le menu ne montre que les premieres. « Mon espace » s'ouvre a toute session
    # et, avec le droit de la rubrique, figure dans le menu : il n'est pas verifie ici.
    policy_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/policy.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r pr_url pr_policy pr_none pr_menu; do
      case $pr_url in *myspace.php*) continue ;; esac
      if [ "$pr_policy" = true ]; then
        expect "profil politiques seules : $pr_url ouverte" 200 "$(code "$BASE$pr_url")"
        [ "$pr_menu" = true ] && contains "profil politiques seules : $pr_url dans le menu" \
          "${pr_url//&/&amp;}\"" oui "$policy_menu"
      elif [ "$pr_none" = true ]; then
        expect "profil politiques seules : $pr_url ouverte a toute session" 200 "$(code "$BASE$pr_url")"
      else
        expect "profil politiques seules : $pr_url refusee" 403 "$(code "$BASE$pr_url")"
        contains "profil politiques seules : $pr_url absente du menu" "${pr_url//&/&amp;}\"" non "$policy_menu"
      fi
    done < <(jq -r '.policy_rights_pages[] | [.url, (.policy|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    expect "profil politiques seules : creer une politique" 403 \
      "$(code -d "add=1&title=Politique%20creee%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/policy.form.php")"
    expect "profil politiques seules : creer une non-conformite" 403 \
      "$(code -d "add=1&title=NC%20creee%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/nonconformity.form.php")"
    expect "profil politiques seules : modifier la configuration" 403 \
      "$(code -d "update_frameworks=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"

    rm -f "$JAR"
    JAR=$policy_saved_jar
    ;;
esac
