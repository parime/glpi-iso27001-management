# shellcheck shell=bash
# Issue #1882 : registre II 901, sous-page de Reglementations. Une regle appartient au dossier
# d'homologation de son systeme (0547) et porte son entite : lecture et modification par entite, fiche,
# tableau et profil. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ii901requirement.php "front/ii901requirement.form.php?id=$(id ii901_A)" \
  "front/ii901requirement.export.php?format=csv&system=$(id accreditation_A)" \
  "front/ii901requirement.export.php?format=pdf&system=$(id accreditation_A)"
ii901_post() { code -d "$1&_glpi_csrf_token=$(csrf)" "$P/ii901requirement.form.php"; }
see_ii901=oui; [ "$ROLE" = none ] && see_ii901=non
ii901_page=$(body "$P/ii901requirement.php?system=$(id accreditation_B)")
contains "registre II 901 : systeme de A" "Homologation fictive securite A" $see_ii901 "$ii901_page"
contains "registre II 901 : systeme de B" "Homologation fictive securite B" "$SEE_B" "$ii901_page"
contains "registre II 901 : avertissement Diffusion Restreinte" "data-ii901-warning" $see_ii901 "$ii901_page"
expect "export II 901 du systeme de B" "$([ "$ROLE" = admin ] && echo 200 || echo 403)" \
  "$(code "$P/ii901requirement.export.php?format=csv&system=$(id accreditation_B)")"
expect "etats II 901 sans jeton CSRF" 403 \
  "$(code -d "save_statuses=1&statuses[$(id ii901_A)]=verified" "$P/ii901requirement.form.php")"
case $ROLE in
  none|reader)
    expect "etats II 901 sans le droit de modifier" 403 "$(ii901_post "save_statuses=1&statuses[$(id ii901_A)]=verified")"
    expect "profil II 901 sans le droit de modifier" 403 \
      "$(ii901_post "set_profile=1&profile=sensitive&system=$(id accreditation_A)")"
    expect "regle II 901 de A sans le droit de modifier" 403 "$(ii901_post "update=1&id=$(id ii901_A)&comment=securite")"
    contains "registre II 901 : aucun enregistrement" 'name="save_statuses"' non "$ii901_page" ;;
  limited|general)
    expect "regle II 901 de B (autre entite)" 403 "$(code "$P/ii901requirement.form.php?id=$(id ii901_B)")"
    expect "modifier une regle II 901 de B" 403 "$(ii901_post "update=1&id=$(id ii901_B)&comment=securite")"
    expect "profil II 901 du systeme de B" 403 \
      "$(ii901_post "set_profile=1&profile=sensitive&system=$(id accreditation_B)")" ;;
  admin)
    expect "regle II 901 de B : super-admin" 200 "$(code "$P/ii901requirement.form.php?id=$(id ii901_B)")" ;;
esac
# Referentiel desactive : tout est refuse, meme au super-admin, puis la selection est remise.
# Chaque famille renvoie en champs caches les referentiels coches des autres : leur union est la selection.
if [ "$ROLE" = admin ]; then
  ii901_selection=$(body "$P/config.php?tab=frameworks" \
    | grep -o 'type="hidden" name="frameworks\[\]" value="[^"]*"' | sed 's/.*value="//;s/"$//' | sort -u)
  ii901_select() { # referentiels actifs, un par ligne sur l'entree standard
    local key data="update_frameworks=1&_glpi_csrf_token=$(csrf)"
    while read -r key; do data="$data&frameworks%5B%5D=$key"; done
    code -d "$data" "$P/config.php"
  }
  contains "selection des referentiels lue : II 901 coche" ii901 oui "$ii901_selection"
  expect "desactiver II 901" 302 "$(grep -vx ii901 <<< "$ii901_selection" | ii901_select)"
  for ii901_url in ii901requirement.php "ii901requirement.form.php?id=$(id ii901_A)" \
    "ii901requirement.export.php?format=csv&system=$(id accreditation_A)"; do
    expect "II 901 desactive : $ii901_url refusee" 403 "$(code "$P/$ii901_url")"
  done
  expect "II 901 desactive : etats refuses" 403 "$(ii901_post "save_statuses=1&statuses[$(id ii901_A)]=verified")"
  expect "remettre la selection des referentiels" 302 "$(ii901_select <<< "$ii901_selection")"
  expect "II 901 remis : registre ouvert" 200 "$(code "$P/ii901requirement.php")"
fi
