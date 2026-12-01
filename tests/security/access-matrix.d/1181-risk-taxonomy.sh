# shellcheck shell=bash
# Issue #1181 : taxonomie hierarchique des risques (configuration, onglet Risques), appetence par
# sous-categorie (page d'appetence), sous-categorie, velocite et tendance sur la fiche du risque.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables). Seuls des envois
# refuses sont tentes, ou des envois du super-admin annules aussitot (aucune donnee laissee).
# Fiche du risque de A : sous-categorie, velocite et tendance ; celui de B reste invisible hors admin.
# Les listes de GLPI (Dropdown::showFromArray) ecrivent leurs attributs entre apostrophes
# (name='velocity') : on cherche l'identifiant de la liste, present quelle que soit la forme des
# guillemets.
risk_main() { tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRisk$main' "$1"; }
case $ROLE in
  limited|admin)
    risk_a=$(risk_main "$(id taxonomy_risk_A)")
    contains "fiche du risque de A : champ sous-categorie" 'dropdown_plugin_grcmanager_riskcategories_id' oui "$risk_a"
    contains "fiche du risque de A : champ velocite" 'dropdown_velocity' oui "$risk_a" ;;
esac
contains "fiche du risque de B (autre entite) : risque" 'Risque taxonomie securite B' $SEE_B \
  "$(risk_main "$(id taxonomy_risk_B)")"

# Page d'appetence en arbre : la sous-categorie y figure pour qui lit le registre sensible.
case $ROLE in
  reader|limited|admin)
    contains "appetence : taxonomie en arbre" 'Sous-categorie securite taxonomie' oui "$(body "$P/riskappetite.php")" ;;
esac

# Appetence d'une sous-categorie : registre sensible en modification, jeton CSRF.
case $ROLE in
  none|reader|general)
    expect "front/riskappetite.php : appetence d'une sous-categorie sans droit" 403 \
      "$(code -d "save_appetite=1&node_appetite[$(id taxonomy_sub)][appetite_level]=low&_glpi_csrf_token=$(csrf)" "$P/riskappetite.php")" ;;
esac
expect "front/riskappetite.php : appetence d'une sous-categorie sans jeton CSRF" 403 \
  "$(code -d "save_appetite=1&node_appetite[$(id taxonomy_sub)][appetite_level]=low" "$P/riskappetite.php")"

# Taxonomie (configuration) : ajouter, renommer, supprimer exigent le droit des registres sensibles.
case $ROLE in
  none|reader|general)
    expect "front/config.php : ajouter une categorie de risque sans droit" 403 \
      "$(code -d "add_risk_category=1&parent=family%3Atechnical&name=Refusee%20securite&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : renommer une categorie de risque sans droit" 403 \
      "$(code -d "update_risk_category=1&id=$(id taxonomy_sub)&name=Refusee%20securite&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : supprimer une categorie de risque sans droit" 403 \
      "$(code -d "purge_risk_category=1&id=$(id taxonomy_sub)&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
esac
expect "front/config.php : ajouter une categorie de risque sans jeton CSRF" 403 \
  "$(code -d "add_risk_category=1&parent=family%3Atechnical&name=Refusee%20securite" "$P/config.php")"

# Une categorie qui porte des risques ne se supprime pas, meme par le super-admin.
case $ROLE in
  admin)
    code -d "purge_risk_category=1&id=$(id taxonomy_sub)&_glpi_csrf_token=$(csrf)" "$P/config.php" > /dev/null
    contains "configuration : categorie utilisee, jamais supprimee" 'Sous-categorie securite taxonomie' oui \
      "$(body "$P/config.php?tab=risks")" ;;
esac
case $ROLE in
  reader|admin)
    page=$(body "$P/config.php?tab=risks")
    contains "configuration, onglet risks : taxonomie des risques" 'id="grc-risk-taxonomy-config"' oui "$page"
    contains "configuration : formulaire d'ajout de categorie" 'name="add_risk_category"' $IS_ADMIN "$page" ;;
esac
