# shellcheck shell=bash
# Issue #1908 : audit de Configuration GLPI Auto comme preuve. Ce plugin n'est pas installe dans la CI :
# aucun cadre, aucune erreur, et le parametre de proposition d'ecart ne propose ni ne renvoie rien.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  reader|admin)
    page=$(body "$P/config.php?tab=connectors")
    contains "configuration, connecteurs : pas de cadre sans Configuration GLPI Auto" 'id="grc-cga-audit-config"' non "$page" ;;
esac
case $ROLE in
  admin)
    page=$(body "$P/nonconformity.form.php?cgacheck=default_credentials_still_active")
    contains "non-conformite : aucun ecart propose sans Configuration GLPI Auto" 'name="_grcmanager_cgacheck"' non "$page"
    page=$(body "$P/nonconformity.form.php?cgacheck=%22%3E%3Csvg%20onload%3Dgrc1908%3E")
    contains "non-conformite : parametre de l'URL jamais restitue" 'svg onload=grc1908' non "$page" ;;
esac
