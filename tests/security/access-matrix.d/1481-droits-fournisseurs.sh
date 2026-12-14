# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Securite des fournisseurs ». Profil « fournisseurs seuls »
# (iso-fournisseurs, entite A) : lecture de la seule rubrique, et des fournisseurs de GLPI, aucun autre
# droit du plugin.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que ses rubriques ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1481-droits-fournisseurs.php (cles user_supplier_only et supplier_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
supplier_only_login() { # ouvre la session d'iso-fournisseurs dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-fournisseurs" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    supplier_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil fournisseurs seuls : connexion" 0 "$(supplier_only_login; echo $?)"

    # Pages de la rubrique : ouvertes.
    for p in supplierrisk.php "supplierrisk.form.php?id=$(id supplierrisk)" supplierquestionnairetemplate.php \
      "section.php?section=suppliersecurity"; do
      expect "profil fournisseurs seuls : front/$p" 200 "$(code "$P/$p")"
    done
    # Autres rubriques et registres sensibles : refuses.
    for p in "control.form.php?id=$(id control)" "risk.form.php?id=$(id risk)" training.php risk.php \
      parkvulnerability.php "businessprocess.form.php?id=$(id process_A)" config.php doraregister.php \
      "section.php?section=audit" "section.php?section=control" "section.php?section=risk" \
      "section.php?section=people"; do
      expect "profil fournisseurs seuls : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu : seules celles du droit de la rubrique, et celles ouvertes a toute
    # session, s'ouvrent ; le menu ne montre que les premieres. « Mon espace » s'ouvre a toute session
    # et, avec le droit des fournisseurs, figure dans le menu : il n'est pas verifie ici.
    supplier_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/supplierrisk.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r rr_url rr_supplier rr_none rr_menu; do
      case $rr_url in *myspace.php*) continue ;; esac
      if [ "$rr_supplier" = true ]; then
        expect "profil fournisseurs seuls : $rr_url ouverte" 200 "$(code "$BASE$rr_url")"
        [ "$rr_menu" = true ] && contains "profil fournisseurs seuls : $rr_url dans le menu" \
          "${rr_url//&/&amp;}\"" oui "$supplier_menu"
      elif [ "$rr_none" = true ]; then
        expect "profil fournisseurs seuls : $rr_url ouverte a toute session" 200 "$(code "$BASE$rr_url")"
      else
        expect "profil fournisseurs seuls : $rr_url refusee" 403 "$(code "$BASE$rr_url")"
        contains "profil fournisseurs seuls : $rr_url absente du menu" "${rr_url//&/&amp;}\"" non "$supplier_menu"
      fi
    done < <(jq -r '.supplier_rights_pages[] | [.url, (.supplier|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    expect "profil fournisseurs seuls : creer un risque fournisseur" 403 \
      "$(code -d "add=1&title=Risque%20fournisseur%20cree%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/supplierrisk.form.php")"
    expect "profil fournisseurs seuls : modifier un risque fournisseur" 403 \
      "$(code -d "update=1&id=$(id supplierrisk)&title=Risque%20securite&_glpi_csrf_token=$(csrf)" "$P/supplierrisk.form.php")"
    expect "profil fournisseurs seuls : supprimer un risque fournisseur" 403 \
      "$(code -d "purge=1&id=$(id supplierrisk)&_glpi_csrf_token=$(csrf)" "$P/supplierrisk.form.php")"
    expect "profil fournisseurs seuls : creer un risque" 403 \
      "$(code -d "add=1&title=Risque%20cree%20securite&_glpi_csrf_token=$(csrf)" "$P/risk.form.php")"
    expect "profil fournisseurs seuls : changer la taille de la matrice" 403 \
      "$(code -d "apply=1&size=5&confirm=1&_glpi_csrf_token=$(csrf)" "$P/riskscale.php")"

    rm -f "$JAR"
    JAR=$supplier_saved_jar
    ;;
esac
