# shellcheck shell=bash
# Issue #1865 : ressources du SMSI (7.1), page front/ismsresources.php et enregistrement
# front/ismsresource.form.php (onglet « Ressources » d'un risque ou d'une mesure).
# - page : droit de la rubrique « Organisation du SMSI » ; montants : droit distinct « Budget du SMSI »,
#   donne au gestionnaire de A et au super-admin, pas au lecteur de A ;
# - general : droit general du SMSI, donc la page, mais ni montant ni partie sur les risques ;
# - une personne limitee a A ne lit ni n'ecrit rien de B ; ecriture sans jeton CSRF refusee.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
RES_PAGE="$P/ismsresources.php"
RES_FORM="$P/ismsresource.form.php"
RES_TAB='GlpiPlugin%5CGrcmanager%5CIsmsResourceTab$1'
res_risk() { tab 'GlpiPlugin%5CGrcmanager%5CRisk' "$RES_TAB" "$1"; }
res_control() { tab 'GlpiPlugin%5CGrcmanager%5CControl' "$RES_TAB" "$1"; }

res_page=403; res_amounts=non; res_risks=non
case $ROLE in reader|limited|general|admin) res_page=200 ;; esac
case $ROLE in reader|limited|admin) res_risks=oui ;; esac
case $ROLE in limited|admin) res_amounts=oui ;; esac
expect "ressources du SMSI : page" "$res_page" "$(code "$RES_PAGE")"
res_body=$(body "$RES_PAGE?year=$(id resource_year)")
contains "ressources du SMSI : ventilation par risque" 'id="grc-res-by-risk"' "$res_risks" "$res_body"
contains "ressources du SMSI : actions de traitement a completer" 'id="grc-res-todo"' "$res_risks" "$res_body"
contains "ressources du SMSI : montant de la mesure de A dans son onglet" 'value="770033"' "$res_amounts" \
  "$(res_control "$(id control)")"
contains "ressources du SMSI : cout reel de l'action de B dans l'onglet du risque" 'value="770044"' "$SEE_B" \
  "$(res_risk "$(id risk_B)")"
expect "ressources du SMSI : enveloppe sans jeton CSRF" 403 \
  "$(code -d "save_envelope=1&fiscal_year=$(id resource_year)&budget=1" "$RES_PAGE")"
expect "ressources du SMSI : onglet sans jeton CSRF" 403 \
  "$(code -d "itemtype=control&items_id=$(id control)&save=1" "$RES_FORM")"

case $ROLE in
  limited)
    contains "ressources du SMSI, gestionnaire : budget de A" 'value="770011"' oui "$res_body"
    contains "ressources du SMSI, gestionnaire : rien de B" '770022' non "$res_body"
    expect "ressources du SMSI, gestionnaire : risque de B refuse" 403 \
      "$(code -d "itemtype=risk&items_id=$(id risk_B)&resource[$(id action_B)][actual]=1&_glpi_csrf_token=$(csrf)" "$RES_FORM")"
    expect "ressources du SMSI, gestionnaire : objet inconnu" 400 \
      "$(code -d "itemtype=user&items_id=2&_glpi_csrf_token=$(csrf)" "$RES_FORM")" ;;
  reader)
    contains "ressources du SMSI, lecteur : effectifs visibles" 'value="1.5"' oui "$res_body"
    contains "ressources du SMSI, lecteur : aucun montant ni commentaire" '770011' non "$res_body"
    contains "ressources du SMSI, lecteur : aucun champ de montant" 'name="budget"' non "$res_body"
    expect "ressources du SMSI, lecteur : enveloppe refusee" 403 \
      "$(code -d "save_envelope=1&fiscal_year=$(id resource_year)&budget=1&_glpi_csrf_token=$(csrf)" "$RES_PAGE")"
    expect "ressources du SMSI, lecteur : cout d'une mesure refuse" 403 \
      "$(code -d "itemtype=control&items_id=$(id control)&resource[new][planned]=1&_glpi_csrf_token=$(csrf)" "$RES_FORM")" ;;
  none|general)
    contains "ressources du SMSI, sans droit : aucun budget" '770011' non "$res_body"
    expect "ressources du SMSI, sans droit : enregistrement refuse" 403 \
      "$(code -d "itemtype=control&items_id=$(id control)&_glpi_csrf_token=$(csrf)" "$RES_FORM")" ;;
esac
