# shellcheck shell=bash
# Issue #1907, lot 2 : effacement des donnees a echeance. Proces-verbal lu avec le droit du registre RGPD et
# l'entite de l'operation ; preparer ou executer demande le droit dedie, que seul le gestionnaire de A a ici
# (le super-admin ne l'a pas). Rien n'est efface : la ligne utilisee n'est pas validee.
# Pages : front/retentiondisposal.php, front/retentiondisposal.form.php, front/config.php (reglage).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
RD="$P/retentiondisposal.php"
RX="$P/retentiondisposal.form.php"
rd_get=200; rd_see=oui; rd_post=403; rd_config=302
case $ROLE in
  none|general) rd_get=403; rd_see=non; rd_config=403 ;;
  reader)       rd_config=403 ;;
  limited)      rd_post=302 ;;
esac
expect "front/retentiondisposal.php : proces-verbal de A" $rd_get "$(code "$RD?id=$(id disposal_A)")"
expect "front/retentiondisposal.php : proces-verbal de B" "$DENY" "$(code "$RD?id=$(id disposal_B)")"
expect "front/retentiondisposal.php : operation inexistante" 403 "$(code "$RD?id=99999999")"
rd_list=$(curl -s -c "$JAR" -b "$JAR" "$P/retentionrule.php")
contains "proces-verbaux d'effacement : celui de A" "Effacement securite A" $rd_see "$rd_list"
contains "proces-verbaux d'effacement : celui de B" "Effacement securite B" "$SEE_B" "$rd_list"
rd_config() { # valeur
  code -d "update_retention_disposal=1&disposal_enabled=$1&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
expect "front/config.php : autoriser l'effacement" $rd_config "$(rd_config 1)"
expect "front/retentiondisposal.form.php : preparer un apercu" $rd_post \
  "$(code -d "prepare=1&rule=$(id retention_root)&start=0&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : executer le proces-verbal de A" $rd_post \
  "$(code -d "execute=1&confirm=1&id=$(id disposal_A)&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : executer l'operation de B" 403 \
  "$(code -d "execute=1&confirm=1&id=$(id disposal_B)&_glpi_csrf_token=$(csrf)" "$RX")"
expect "front/retentiondisposal.form.php : sans jeton CSRF" 403 \
  "$(code -d "prepare=1&rule=$(id retention_root)" "$RX")"
if [ "$ROLE" = limited ]; then
  expect "front/retentiondisposal.form.php : preparer sur la ligne de B" 403 \
    "$(code -d "prepare=1&rule=$(id retention_B)&start=0&_glpi_csrf_token=$(csrf)" "$RX")"
  contains "effacement refuse : le document de A reste a echeance" "Document echu securite A" oui \
    "$(curl -s -c "$JAR" -b "$JAR" "$P/retentionrule.php?rule=$(id retention_root)")"
fi
expect "front/config.php : interdire de nouveau l'effacement" $rd_config "$(rd_config "")"
# GLPI 12 fait ressaisir le mot de passe avant de lire un compte : la page et l'envoi y conduisent, puis le
# formulaire est rejoue avec ses donnees. Session neuve, car celle de la matrice l'a deja ressaisi.
if [ "$ROLE" = admin ]; then
  rd_jar=$JAR; JAR=$(mktemp); rm -f "$JAR"
  rd_token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
  curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=$LOGIN" --data-urlencode "login_password=$PASSWORD" \
    --data-urlencode "_glpi_csrf_token=$rd_token" -d noAUTO=1 "$BASE/front/login.php"
  rd_target() { # arguments de curl : « ReAuth » ou « direct »
    case $(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' "$@") in
      */ReAuth/*) echo ReAuth ;; *) echo direct ;;
    esac
  }
  rd_want=direct
  case $reauth in */ReAuth/*) rd_want=ReAuth ;; esac
  expect "front/retentionrule.php : comptes, mot de passe demande par GLPI 12 seulement" $rd_want \
    "$(rd_target "$RR?rule=$(id retention_accounts)")"
  # Issue #1824 : meme regle avant d'exporter les donnees d'une personne ou d'anonymiser son compte.
  for rd_url in "json=$(id dsr_A)" "preview=$(id dsr_A)"; do
    expect "front/datasubjectexecution.form.php?${rd_url%%=*} : mot de passe demande par GLPI 12 seulement" $rd_want \
      "$(rd_target "$P/datasubjectexecution.form.php?$rd_url")"
  done
  for rd_action in export_pdf erase; do
    [ "$rd_want" = ReAuth ] || break
    expect "front/datasubjectexecution.form.php, $rd_action : mot de passe demande par GLPI 12" ReAuth \
      "$(rd_target -d "$rd_action=1&confirm=1&id=$(id dsr_A)&users_id_subject=$(id dsr_subject_A)&fingerprint=x&_glpi_csrf_token=$(csrf)" \
        "$P/datasubjectexecution.form.php")"
  done
  expect "front/retentionexception.form.php : compte, mot de passe demande par GLPI 12 seulement" $rd_want \
    "$(rd_target -d "save=1&rule=$(id retention_accounts)&itemtype=User&items_id=2&reason_type=other&reason=&_glpi_csrf_token=$(csrf)" "$RE")"
  if [ "$rd_want" = ReAuth ]; then
    rd_replay=$(curl -s -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' --data-urlencode "user_input=$PASSWORD" \
      -d "_glpi_csrf_token=x" "$BASE/ReAuth/Verify")
    contains "mot de passe ressaisi : le formulaire est rejoue" "retentionexception.form.php" oui "$rd_replay"
    contains "mot de passe ressaisi : ses donnees sont gardees" 'name="itemtype" value="User"' oui "$rd_replay"
    expect "mot de passe ressaisi : la liste des comptes s'ouvre" 200 "$(code "$RR?rule=$(id retention_accounts)")"
  fi
  rm -f "$JAR"; JAR=$rd_jar
fi
