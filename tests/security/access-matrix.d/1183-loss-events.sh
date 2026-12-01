# shellcheck shell=bash
# Issue #1183 : base des evenements de perte. Lecture avec le droit du registre des risques (registre
# sensible), dans les entites de la session ; ecriture avec le droit de creer ou modifier, jeton
# CSRF verifie par GLPI. Le profil sans registres sensibles n'y a pas acces.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/lossevent.php
case $ROLE in
  general) expect "front/lossevent.php : sans le droit des risques" 403 "$(code "$P/lossevent.php")" ;;
  limited) expect "front/lossevent.php : gestionnaire des risques" 200 "$(code "$P/lossevent.php")" ;;
esac
see_loss=non; case $ROLE in reader|limited|admin) see_loss=oui ;; esac
loss_list=$(curl -s -c "$JAR" -b "$JAR" "$P/lossevent.php")
contains "registre des pertes : perte de A" "Perte fictive securite A" $see_loss "$loss_list"
contains "registre des pertes : perte de B" "Perte fictive securite B" $SEE_B "$loss_list"
contains "onglet Evenements de perte du risque de A" "Perte fictive securite A" $see_loss \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CLossEvent$1' "$(id risk)")"
contains "onglet Evenements de perte du risque de B" "Perte fictive securite B" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CLossEvent$1' "$(id risk_B)")"
contains "onglet Evenements de perte de l'incident de A" "Perte fictive securite A" $see_loss \
  "$(tab PluginGrcmanagerSecurityIncident 'GlpiPlugin%5CGrcmanager%5CLossEvent$1' "$(id incident_A)")"
case $ROLE in
  none|general)
    expect "front/lossevent.form.php : fiche d'une perte de A : sans le droit des risques" 403 "$(code "$P/lossevent.form.php?id=$(id lossevent_A)")" ;;
  reader|limited)
    expect "front/lossevent.form.php : fiche d'une perte de A" 200 "$(code "$P/lossevent.form.php?id=$(id lossevent_A)")"
    expect "front/lossevent.form.php : fiche d'une perte de B (autre entite)" 403 "$(code "$P/lossevent.form.php?id=$(id lossevent_B)")" ;;
  admin)
    expect "front/lossevent.form.php : fiche d'une perte de B : super-admin" 200 "$(code "$P/lossevent.form.php?id=$(id lossevent_B)")" ;;
esac
expect "front/lossevent.form.php : ajout d'une perte sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&event_date=2099-01-01&plugin_grcmanager_risks_id=$(id risk)" "$P/lossevent.form.php")"
case $ROLE in
  none|general|reader)
    expect "front/lossevent.form.php : ajout d'une perte sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&event_date=2099-01-01&plugin_grcmanager_risks_id=$(id risk)&_glpi_csrf_token=$(csrf)" "$P/lossevent.form.php")"
    expect "front/lossevent.form.php : suppression d'une perte de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id lossevent_A)&_glpi_csrf_token=$(csrf)" "$P/lossevent.form.php")" ;;
  limited)
    expect "front/lossevent.form.php : suppression d'une perte de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id lossevent_B)&_glpi_csrf_token=$(csrf)" "$P/lossevent.form.php")" ;;
esac
