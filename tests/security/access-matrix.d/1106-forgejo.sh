# shellcheck shell=bash
# Issue #1106 : connexion Forgejo / Gitea dans l'onglet Connecteurs (jeton jamais reaffiche,
# enregistrement et essai refuses en lecture seule) ; tickets de securite lus visibles par entite.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none|general) FJ_TAB=non ;;
  *)            FJ_TAB=oui ;;
esac
contains "onglet Securite du code d'une application Forgejo de A" "Ticket Forgejo securite A" $FJ_TAB \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCodeSecurity$1' "$(id appliance_forgejo_A)")"
contains "onglet Securite du code d'une application Forgejo de B" "Ticket Forgejo securite B" $SEE_B \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCodeSecurity$1' "$(id appliance_forgejo_B)")"
case $ROLE in
  reader)
    page=$(body "$P/codesecurity.php")
    contains "securite du code : ticket Forgejo de A" "Ticket Forgejo securite A" oui "$page"
    contains "securite du code : aucun ticket Forgejo de B" "Ticket Forgejo securite B" non "$page"
    contains "configuration, Connecteurs : champ Forgejo en lecture" 'name="codesecurity_forgejo_token"' oui \
      "$(body "$P/config.php?tab=connectors")"
    expect "front/config.php : connexion Forgejo en lecture seule" 403 \
      "$(code -d "save_codesecurity=1&codesecurity_forgejo_url_host=forgejo.example.test&codesecurity_forgejo_labels=security&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  limited|admin)
    page=$(body "$P/config.php?tab=connectors")
    contains "configuration, Connecteurs : jeton Forgejo jamais reaffiche" \
      'name="codesecurity_forgejo_token" value=""' oui "$page"
    contains "configuration, Connecteurs : etiquettes de securite Forgejo" 'name="codesecurity_forgejo_labels"' oui "$page"
    expect "front/config.php : connexion Forgejo sans jeton CSRF" 403 \
      "$(code -d "save_codesecurity=1&codesecurity_forgejo_url_host=forgejo.example.test" "$P/config.php")" ;;
esac
