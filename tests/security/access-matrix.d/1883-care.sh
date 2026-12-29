# shellcheck shell=bash
# Issue #1883 : registre CaRE (sante), sous-page de Reglementations. Un objectif appartient au registre de
# son entite (lecture et modification par entite, fiche et tableau). A suit le domaine 1 bis, B les
# domaines 1 et 2 : seul le registre de B contient D2.O4.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/careobjective.php front/careobjective.export.php?format=csv \
  front/careobjective.export.php?format=pdf "front/careobjective.form.php?id=$(id care_A)"
care_post() { # page, donnees
  code -d "$2&_glpi_csrf_token=$(csrf)" "$P/$1"
}
case $ROLE in
  none)
    expect "objectif CaRE de A, sans droit" 403 "$(code "$P/careobjective.form.php?id=$(id care_A)")"
    expect "etats CaRE sans droit" 403 \
      "$(care_post careobjective.form.php "save_objectives=1&statuses[$(id care_A)]=verified")"
    expect "domaines CaRE sans droit" 403 \
      "$(care_post config.php "update_care_entities=1&care[$(id care_entity_A)][type]=ght&care[$(id care_entity_A)][domain1]=1")"
    ;;
  reader)
    expect "etats CaRE en lecture" 403 \
      "$(care_post careobjective.form.php "save_objectives=1&statuses[$(id care_A)]=verified")"
    contains "registre CaRE : aucun enregistrement en lecture" 'name="save_objectives"' non \
      "$(body "$P/careobjective.php")"
    ;;
  limited|admin)
    expect "objectif CaRE, entite A" 200 "$(code "$P/careobjective.form.php?id=$(id care_A)")"
    expect "objectif CaRE, entite B" "$DENY" "$(code "$P/careobjective.form.php?id=$(id care_B)")"
    expect "modifier un objectif CaRE de B" "$([ "$ROLE" = admin ] && echo 302 || echo 403)" \
      "$(care_post careobjective.form.php "update=1&id=$(id care_B)&comment=securite")"
    contains "export CaRE : registre de B" "D2.O4" "$SEE_B" \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/careobjective.export.php?format=csv&entities_id=$(id care_entity_B)")"
    ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin (donc a tous les profils, dont le droit
# est plus faible), puis la selection du jeu de donnees est remise. Seul le super-admin peut la changer.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  care_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  care_frameworks() { # referentiels actifs
    local data=update_frameworks=1 key
    for key in "$@"; do data="$data&frameworks%5B%5D=$key"; done
    care_post config.php "$data"
  }
  contains "selection des referentiels lue : CaRE coche" care oui "$care_selection"
  # shellcheck disable=SC2046 # cles sans espace, une par argument
  expect "desactiver CaRE" 302 "$(care_frameworks $(grep -vx care <<< "$care_selection"))"
  for care_page in careobjective.php "careobjective.export.php?format=csv" \
    "careobjective.export.php?format=pdf" "careobjective.form.php?id=$(id care_A)"; do
    expect "CaRE desactive : $care_page refusee" 403 "$(code "$P/$care_page")"
  done
  expect "CaRE desactive : etats refuses" 403 \
    "$(care_post careobjective.form.php "save_objectives=1&statuses[$(id care_A)]=verified")"
  expect "CaRE desactive : modification refusee" 403 \
    "$(care_post careobjective.form.php "update=1&id=$(id care_A)&comment=securite")"
  # shellcheck disable=SC2086 # cles sans espace, une par argument
  expect "remettre la selection des referentiels" 302 "$(care_frameworks $care_selection)"
  expect "CaRE remis : registre ouvert" 200 "$(code "$P/careobjective.php")"
fi
