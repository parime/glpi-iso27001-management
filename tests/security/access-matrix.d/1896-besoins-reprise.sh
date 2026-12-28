# shellcheck shell=bash
# Issue #1896 : onglet Ressources de reprise d'un processus metier et son point d'envoi. Droit de la
# continuite et entite du processus ; le processus de B n'est ni ouvert, ni nomme, ni modifiable.
# Page : front/recoveryresource.form.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
rn_tab() { # id du processus
  tab GlpiPlugin%5CGrcmanager%5CBusinessProcess 'GlpiPlugin%5CGrcmanager%5CRecoveryResource$1' "$1"
}
rn_post() { # parametres
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/recoveryresource.form.php"
}
rn_fk=plugin_grcmanager_businessprocesses_id
case $ROLE in
  none|general)
    contains "onglet Ressources de reprise du processus A : rien" "Palier securite A" non "$(rn_tab "$(id process_A)")"
    expect "front/recoveryresource.form.php : sans le droit de la continuite" 403 \
      "$(rn_post "save_levels=1&$rn_fk=$(id process_A)&levels[4][percent]=10")"
    ;;
  reader|limited)
    rn_html=$(rn_tab "$(id process_A)")
    contains "onglet Ressources de reprise du processus A" "Palier securite A" oui "$rn_html"
    contains "onglet Ressources de reprise : site de repli de A" "Repli securite A" oui "$rn_html"
    contains "onglet Ressources de reprise : processus de B jamais nomme" "Processus securite B" non "$rn_html"
    contains "onglet Ressources de reprise du processus B : rien" "Palier securite B" non "$(rn_tab "$(id process_B)")"
    expect "front/recoveryresource.form.php : paliers du processus de B" 403 \
      "$(rn_post "save_levels=1&$rn_fk=$(id process_B)&levels[4][percent]=10")"
    expect "front/recoveryresource.form.php : retirer une ressource de B" 403 \
      "$(rn_post "purge=1&id=$(id recoveryitem_B)")"
    expect "front/recoveryresource.form.php : capacite depuis la ressource de B" 403 \
      "$(rn_post "save_capacity=1&id=$(id recoverysite_B)&capacity=9")"
    if [ "$ROLE" = reader ]; then
      expect "front/recoveryresource.form.php : paliers en lecture seule" 403 \
        "$(rn_post "save_levels=1&$rn_fk=$(id process_A)&levels[4][percent]=10")"
      expect "front/recoveryresource.form.php : retirer en lecture seule" 403 \
        "$(rn_post "purge=1&id=$(id recoveryitem_A)")"
    else
      expect "front/recoveryresource.form.php : dependance de B introuvable" 404 \
        "$(rn_post "add=1&$rn_fk=$(id process_A)&itemtype=&dependency=Computer:$(id computer_B)")"
      expect "front/recoveryresource.form.php : type non prevu introuvable" 404 \
        "$(rn_post "add=1&$rn_fk=$(id process_A)&itemtype=Profile&items_id=4")"
      expect "front/recoveryresource.form.php : capacite d'une ressource qui n'est pas un lieu" 403 \
        "$(rn_post "save_capacity=1&id=$(id recoveryitem_A)&capacity=9")"
      expect "front/recoveryresource.form.php : capacite du site de A" 302 \
        "$(rn_post "save_capacity=1&id=$(id recoverysite_A)&capacity=2")"
    fi
    ;;
  admin)
    contains "onglet Ressources de reprise du processus B (super-admin)" "Palier securite B" oui "$(rn_tab "$(id process_B)")"
    contains "onglet Ressources de reprise : site partage avec B (super-admin)" "Processus securite B" oui \
      "$(rn_tab "$(id process_A)")"
    expect "front/recoveryresource.form.php : ouvert directement" 400 "$(code "$P/recoveryresource.form.php")"
    expect "front/recoveryresource.form.php : sans jeton CSRF" 403 \
      "$(code -d "purge=1&id=$(id recoveryitem_A)" "$P/recoveryresource.form.php")"
    ;;
esac
