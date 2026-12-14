# shellcheck shell=bash
# Issue #1481 : droit des audits (rubrique « Audits et preuves »). Profil « audits seuls » (iso-audits,
# entite A) : lecture des seuls audits, aucun autre droit du plugin ; les preuves des mesures restent
# sous le droit commun.
# - ses pages s'ouvrent (200), toutes les autres pages du plugin lui sont refusees (403), sauf celles
#   ouvertes a toute session ;
# - le menu ne lui montre que ses rubriques ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Jeu de donnees : setup.d/1481-droits-audits.php (cles user_audit_only et audit_rights_pages).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
audit_only_login() { # ouvre la session d'iso-audits dans $JAR ; 0 si elle est ouverte
  local try token
  for try in 1 2 3; do
    rm -f "$JAR"
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=iso-audits" \
      --data-urlencode "login_password=Secrev#2026" --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 \
      "$BASE/front/login.php"
    [ "$(code "$BASE/front/central.php")" = 200 ] && return 0
    sleep 2
  done
  return 1
}

case $ROLE in
  reader)
    audit_saved_jar=$JAR
    JAR=$(mktemp)
    expect "profil audits seuls : connexion" 0 "$(audit_only_login; echo $?)"

    # Pages de la rubrique : ouvertes.
    for p in audit.php "audit.form.php?id=$(id audit)" auditprogramme.php "section.php?section=audit"; do
      expect "profil audits seuls : front/$p" 200 "$(code "$P/$p")"
    done
    # Autres rubriques et registres sensibles : refuses.
    for p in "control.form.php?id=$(id control)" "risk.form.php?id=$(id risk)" training.php risk.php \
      "supplierrisk.form.php?id=$(id supplierrisk)" policy.php nonconformity.php config.php evidence.php \
      "section.php?section=control" "section.php?section=risk" "section.php?section=people"; do
      expect "profil audits seuls : front/$p refusee" 403 "$(code "$P/$p")"
    done

    # Pages des rubriques de menu : seules celles du droit de la rubrique, et celles ouvertes a toute
    # session, s'ouvrent ; le menu ne montre que les premieres. « Mon espace » s'ouvre a toute session
    # et, avec le droit des audits, figure dans le menu : il n'est pas verifie ici.
    audit_menu=$(curl -s -c "$JAR" -b "$JAR" "$P/audit.php" | tr '\n\r' '  ' | grep -o '<aside.*</aside>')
    while IFS=$'\t' read -r rr_url rr_audit rr_none rr_menu; do
      case $rr_url in *myspace.php*) continue ;; esac
      if [ "$rr_audit" = true ]; then
        expect "profil audits seuls : $rr_url ouverte" 200 "$(code "$BASE$rr_url")"
        [ "$rr_menu" = true ] && contains "profil audits seuls : $rr_url dans le menu" \
          "${rr_url//&/&amp;}\"" oui "$audit_menu"
      elif [ "$rr_none" = true ]; then
        expect "profil audits seuls : $rr_url ouverte a toute session" 200 "$(code "$BASE$rr_url")"
      else
        expect "profil audits seuls : $rr_url refusee" 403 "$(code "$BASE$rr_url")"
        contains "profil audits seuls : $rr_url absente du menu" "${rr_url//&/&amp;}\"" non "$audit_menu"
      fi
    done < <(jq -r '.audit_rights_pages[] | [.url, (.audit|tostring), (.none|tostring), (.menu|tostring)] | @tsv' <<< "$IDS")

    # Aucune ecriture en lecture seule.
    expect "profil audits seuls : creer un audit" 403 \
      "$(code -d "add=1&title=Audit%20cree%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"
    expect "profil audits seuls : modifier un audit" 403 \
      "$(code -d "update=1&id=$(id audit)&title=Audit%20securite&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"
    expect "profil audits seuls : supprimer un audit" 403 \
      "$(code -d "purge=1&id=$(id audit)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"
    expect "profil audits seuls : creer une non-conformite" 403 \
      "$(code -d "add=1&name=NC%20creee%20securite&_glpi_csrf_token=$(csrf)" "$P/nonconformity.form.php")"
    expect "profil audits seuls : modifier la configuration" 403 \
      "$(code -d "update_frameworks=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"

    rm -f "$JAR"
    JAR=$audit_saved_jar
    ;;
esac
