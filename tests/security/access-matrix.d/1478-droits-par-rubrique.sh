# shellcheck shell=bash
# Issue #1478 : droits par rubrique. Profil « formations seules » (iso-formations, entite A) : lecture de
# la seule rubrique « Personnes et sensibilisation » et des utilisateurs, aucun autre droit du plugin.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que sa rubrique ;
# - aucune ecriture en lecture seule (creation, modification, suppression, actions des pages).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies) : la CI compare
# le nombre de lignes de chaque table avant et apres les profils en lecture seule, ce profil compris.
# Jeu de donnees : setup.d/1478-droits-par-rubrique.php (cles user_people_only et section_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
people_only_login() { # ouvre la session d'iso-formations dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-formations" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    people_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil formations seules : connexion" 0 "$(people_only_login; echo $?)"

    # Pages de la rubrique : ouvertes ; toutes les autres pages du plugin : refusees.
    for p in training.php "training.form.php?id=$(id training)" "training.report.php?id=$(id training)" \
      phishingcampaign.php "phishingcampaign.form.php?id=$(id phishing_A)" "phishingimport.php?example=1" \
      personnelcompliance.php "personnelcompliance.export.php?format=csv" ismsfunction.php \
      "ismsfunction.form.php?id=$(id ismsfunction_A)" competence.php competencedeclaration.php \
      "section.php?section=people" dashboard.php; do
      expect "profil formations seules : front/$p" 200 "$(code "$P/$p")"
    done
    for p in $READABLE; do
      case $p in
        front/training*|front/phishing*|front/personnelcompliance*|front/ismsfunction*|front/competence*) continue ;;
        # Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
        front/dashboard.php) continue ;;
      esac
      expect "profil formations seules : $p refusee" 403 "$(code "$BASE/plugins/grcmanager/$p")"
    done
    for p in "risk.form.php?id=$(id risk)" "control.form.php?id=$(id control)" \
      "supplierrisk.form.php?id=$(id supplierrisk)" "businessprocess.form.php?id=$(id process_A)" \
      "section.php?section=risk" "section.php?section=audit" "section.php?section=control" \
      "section.php?section=suppliersecurity" "section.php?section=ismsorganisation"; do
      expect "profil formations seules : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu (setup.d/1037-menu-sections.php) : seules celles du droit de la
    # rubrique, et celles ouvertes a toute session, s'ouvrent ; le menu ne montre que les premieres.
    people_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/training.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r sr_url sr_people sr_none sr_menu; do
      if [ "$sr_people" = true ]; then
        expect "profil formations seules : $sr_url ouverte" 200 "$(code "$BASE$sr_url")"
        [ "$sr_menu" = true ] && contains "profil formations seules : $sr_url dans le menu" \
          "${sr_url//&/&amp;}\"" oui "$people_menu"
      elif [ "$sr_none" = true ]; then
        expect "profil formations seules : $sr_url ouverte a toute session" 200 "$(code "$BASE$sr_url")"
      else
        expect "profil formations seules : $sr_url refusee" 403 "$(code "$BASE$sr_url")"
        contains "profil formations seules : $sr_url absente du menu" "${sr_url//&/&amp;}\"" non "$people_menu"
      fi
    done < <(jq -r '.section_rights_pages[] | [.url, (.people|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    t=$(csrf)
    expect "profil formations seules : creer une formation" 403 \
      "$(code -d "add=1&title=Formation%20creee%20securite&entities_id=$(id a)&_glpi_csrf_token=$t" "$P/training.form.php")"
    expect "profil formations seules : modifier une formation" 403 \
      "$(code -d "update=1&id=$(id training)&title=Formation%20securite&_glpi_csrf_token=$(csrf)" "$P/training.form.php")"
    expect "profil formations seules : formation a la corbeille" 403 \
      "$(code -d "delete=1&id=$(id training)&_glpi_csrf_token=$(csrf)" "$P/training.form.php")"
    expect "profil formations seules : supprimer une formation" 403 \
      "$(code -d "purge=1&id=$(id training)&_glpi_csrf_token=$(csrf)" "$P/training.form.php")"
    expect "profil formations seules : fonctions du SMSI par defaut" 403 \
      "$(code -d "add_defaults=1&_glpi_csrf_token=$(csrf)" "$P/ismsfunction.php")"
    expect "profil formations seules : modifier une fonction du SMSI" 403 \
      "$(code -d "update=1&id=$(id ismsfunction_A)&_glpi_csrf_token=$(csrf)" "$P/ismsfunction.form.php")"
    expect "profil formations seules : creer une campagne d'hameconnage" 403 \
      "$(code -d "add=1&name=Campagne%20creee%20securite&_glpi_csrf_token=$(csrf)" "$P/phishingcampaign.form.php")"
    expect "profil formations seules : effacer les resultats par personne d'une campagne" 403 \
      "$(code -d "anonymize=1&id=$(id phishing_A)&_glpi_csrf_token=$(csrf)" "$P/phishingcampaign.form.php")"
    expect "profil formations seules : creer une competence" 403 \
      "$(code -d "add=1&name=Competence%20creee%20securite&_glpi_csrf_token=$(csrf)" "$P/competence.form.php")"
    expect "profil formations seules : modifier la configuration" 403 \
      "$(code -d "update_frameworks=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "profil formations seules : creer un risque" 403 \
      "$(code -d "add=1&title=Risque%20cree%20securite&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"

    rm -f "$JAR"
    JAR=$people_saved_jar
    ;;
esac
