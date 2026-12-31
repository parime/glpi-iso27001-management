# shellcheck shell=bash
# Issue #1441 : canal de signalement anonyme. Registre (front/whistleblowreport.php et
# front/whistleblowreport.form.php) : droit dedie, accorde a aucun profil par defaut (pas meme le
# super-admin) ; le jeu de donnees le donne au seul gestionnaire de A, qui ne voit que A ; jeton CSRF ;
# reglage reserve a qui a aussi le droit de configuration de GLPI. Page publique
# (front/whistleblowing.php, sans session) : en-tetes de securite, envoi sans jeton refuse, signalement
# envoye avec un code de suivi, code faux refuse, code jamais lu dans l'adresse, ni entite ni nom de
# gestionnaire, limitation de debit, introuvable une fois desactivee. La page publique ne depend pas du
# profil : testee une fois (super-admin), apres les profils comptes en base.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
W=$P/whistleblowreport.php
F=$P/whistleblowreport.form.php
list_code=403 form_a=403 handle_a=403
case $ROLE in
  limited) list_code=200; form_a=200; handle_a=302 ;;
esac
case $ROLE in
  none|reader|general|admin) expect "front/whistleblowreport.php : sans le droit dedie" 403 "$(code "$W")" ;;
  limited) expect "front/whistleblowreport.php : gestionnaire du canal" 200 "$(code "$W")" ;;
esac
expect "front/whistleblowreport.form.php : signalement de A" $form_a "$(code "$F?id=$(id whistleblow_A)")"
expect "front/whistleblowreport.form.php : signalement de B (autre entite)" 403 "$(code "$F?id=$(id whistleblow_B)")"
wb_list=$(curl -s -c "$JAR" -b "$JAR" "$W?filter=all")
see_wb=non; [ $list_code = 200 ] && see_wb=oui
contains "registre : signalement de A" "Signalement anonyme securite A" $see_wb "$wb_list"
contains "registre : signalement de B jamais montre" "Signalement anonyme securite B" non "$wb_list"
contains "registre : badge des delais" "grc-wb-ack-" $see_wb "$wb_list"
expect "accuser reception sans jeton CSRF" 403 \
  "$(code -d "acknowledge=1&id=$(id whistleblow_A)" "$F")"
expect "repondre a l'auteur de A" $handle_a \
  "$(code -d "reply=1&id=$(id whistleblow_A)&message=Reponse+matrice&_glpi_csrf_token=$(csrf)" "$F")"
expect "repondre a l'auteur de B (autre entite)" 403 \
  "$(code -d "reply=1&id=$(id whistleblow_B)&message=Reponse+matrice&_glpi_csrf_token=$(csrf)" "$F")"
expect "supprimer un signalement ouvert" 403 \
  "$(code -d "purge=1&id=$(id whistleblow_B)&_glpi_csrf_token=$(csrf)" "$F")"
case $ROLE in
  limited)
    form=$(curl -s -c "$JAR" -b "$JAR" "$F?id=$(id whistleblow_A)")
    contains "fiche : reponse enregistree" "Reponse matrice" oui "$form"
    contains "fiche : jamais le code de suivi" "$(id portal_token_wb_code_whistleblow_A)" non "$form"
    # L'auteur anonyme lit la reponse avec son code, sans compte. Controle fait ici, juste apres l'envoi, et
    # non par le super-admin : la CI lance les deux profils sur deux instances separees.
    wb_jar=$(mktemp)
    wb_public() { curl -s -c "$wb_jar" -b "$wb_jar" -H "Sec-Fetch-Site: $(site "$@")" "$@"; }
    wb_token=$(wb_public "$P/whistleblowing.php" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
    contains "canal public : reponse du gestionnaire lue" "Reponse matrice" oui \
      "$(wb_public -d "action=follow&code=$(id portal_token_wb_code_whistleblow_A)&_glpi_csrf_token=$wb_token" "$P/whistleblowing.php")"
    rm -f "$wb_jar" ;;
esac
wb_config=403; [ "$ROLE" = admin ] && wb_config=302
expect "regler le canal d'alerte" $wb_config \
  "$(code -d "update_whistleblowing=1&whistleblowing_enabled=1&whistleblowing_entity=$(id a)&_glpi_csrf_token=$(csrf)" "$P/config.php")"

if [ "$ROLE" = admin ]; then
  S=$P/whistleblowing.php
  # Session anonyme : un pot a cookies neuf, jamais celui du super-admin.
  AJAR=$(mktemp)
  acode() { curl -s -o /dev/null -w '%{http_code}' -c "$AJAR" -b "$AJAR" -H "Sec-Fetch-Site: $(site "$@")" "$@"; }
  abody() { curl -s -c "$AJAR" -b "$AJAR" -H "Sec-Fetch-Site: $(site "$@")" "$@"; }
  atoken() { abody "$S" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
  headers=$(curl -s -D - -o /dev/null "$S")
  contains "canal public : politique de securite du contenu" "default-src 'none'" oui "$headers"
  contains "canal public : pas d'affichage dans un cadre" "X-Frame-Options: DENY" oui "$headers"
  contains "canal public : pas de referent" "Referrer-Policy: no-referrer" oui "$headers"
  contains "canal public : pas de cache" "no-store" oui "$headers"
  page=$(abody "$S")
  expect "front/whistleblowing.php : sans compte" 200 "$(acode "$S")"
  contains "canal public : formulaire" "grc-wb-report-form" oui "$page"
  contains "canal public : ni entite" "Securite ISO A" non "$page"
  expect "canal public : envoi sans jeton CSRF" 403 \
    "$(acode -d "action=report&category=security&name=Sans+jeton+matrice+securite&content=x" "$S")"
  sent=$(abody -d "action=report&category=security&name=Envoi+matrice+securite&content=Texte+fictif&_glpi_csrf_token=$(atoken)" "$S")
  contains "canal public : signalement envoye" "grc-wb-sent" oui "$sent"
  code_sent=$(grep -o 'id="grc-wb-code-value">[^<]*' <<< "$sent" | sed 's/.*>//')
  expect "canal public : code de suivi de 39 caracteres" 39 "${#code_sent}"
  incomplete=$(acode -d "action=report&category=security&name=&content=x&_glpi_csrf_token=$(atoken)" "$S")
  expect "canal public : envoi incomplet refuse" 422 "$incomplete"
  follow=$(abody -d "action=follow&code=$code_sent&_glpi_csrf_token=$(atoken)" "$S")
  contains "canal public : suivi avec le code" "Envoi matrice securite" oui "$follow"
  contains "canal public : suivi sans entite" "Securite ISO A" non "$follow"
  follow_a=$(abody -d "action=follow&code=$(id portal_token_wb_code_whistleblow_A)&_glpi_csrf_token=$(atoken)" "$S")
  contains "canal public : suivi du signalement de A" "Signalement anonyme securite A" oui "$follow_a"
  contains "canal public : jamais le nom du gestionnaire" "iso-gestionnaire" non "$follow_a"
  message=$(abody -d "action=message&code=$code_sent&content=Complement+fictif&_glpi_csrf_token=$(atoken)" "$S")
  contains "canal public : message de l'auteur" "grc-wb-message-sent" oui "$message"
  # Le code n'est jamais lu dans l'adresse : la page montre le formulaire, pas le signalement.
  by_get=$(abody "$S?code=$code_sent")
  contains "canal public : code dans l'adresse ignore" "Envoi matrice securite" non "$by_get"
  expect "canal public : code inconnu" 422 \
    "$(acode -d "action=follow&code=AAAA-AAAA-AAAA-AAAA-AAAA-AAAA-AAAA-AAAA&_glpi_csrf_token=$(atoken)" "$S")"
  # Signalement envoyé visible du seul gestionnaire de A : le super-admin n'a pas le droit dédié.
  expect "registre : refuse au super-admin" 403 "$(code "$W")"
  # Codes faux : 10 par heure et par adresse, puis refus (compteur vidé par setup.php).
  last=""
  for _ in $(seq 1 11); do
    last=$(acode -d "action=follow&code=BBBB-BBBB-BBBB-BBBB-BBBB-BBBB-BBBB-BBBB&_glpi_csrf_token=$(atoken)" "$S")
  done
  expect "canal public : limitation des codes faux" 429 "$last"
  # Désactivé : introuvable ; puis rouvert pour la suite.
  expect "fermer le canal d'alerte" 302 \
    "$(code -d "update_whistleblowing=1&whistleblowing_entity=$(id a)&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "canal public ferme : introuvable" 404 "$(acode "$S")"
  code -d "update_whistleblowing=1&whistleblowing_enabled=1&whistleblowing_entity=$(id a)&_glpi_csrf_token=$(csrf)" \
    "$P/config.php" > /dev/null
  rm -f "$AJAR"
fi
