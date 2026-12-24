# shellcheck shell=bash
# Issue #1823 : « Activite d'un compte » (setup.d/1823-activite-compte.php). Fragment charge par
# tests/security/access-matrix.sh (memes fonctions et variables). Page : front/accountactivity.php.
# - droit des registres sensibles exige (none et general : 403), lecture du compte vise exigee
#   (compte de l'entite B : 403 hors super-admin) ;
# - une ligne d'historique n'est detaillee qu'avec le droit du coeur « Historique » et la lecture de
#   l'element : le gestionnaire et le lecteur (sans ce droit) ne voient aucun nom, seulement le compte ;
#   l'enqueteur de A (avec ce droit) voit le PC de A, jamais celui de B ; le super-admin voit tout ;
# - « Joindre a l'incident » : envoi sans jeton refuse, droit de modifier l'incident exige.
target_a=$(id enquete_1823_a)
target_b=$(id enquete_1823_b)
activity_a=$(curl -s -c "$JAR" -b "$JAR" "$P/accountactivity.php?users_id=$target_a")
attach_a() { # [jeton : oui|non]
  local token=(-d "_glpi_csrf_token=$(csrf)")
  [ "${1:-oui}" = non ] && token=()
  code -d attach=1 -d "users_id=$target_a" -d "plugin_grcmanager_securityincidents_id=$(id incident_A)" \
    "${token[@]}" "$P/accountactivity.php"
}
case $ROLE in
  none|general)
    expect "activite d'un compte : sans le droit des registres sensibles" 403 "$(code "$P/accountactivity.php")"
    expect "activite d'un compte : compte de A sans droit" 403 "$(code "$P/accountactivity.php?users_id=$target_a")"
    expect "activite d'un compte : joindre sans droit" 403 "$(attach_a)"
    ;;
  reader|limited)
    expect "activite d'un compte : page ouverte" 200 "$(code "$P/accountactivity.php")"
    contains "activite d'un compte : compte de A examine" 'id="grc-account-activity-title"' oui "$activity_a"
    contains "activite d'un compte : PC de A non nomme sans le droit Historique" "PC securite A" non "$activity_a"
    contains "activite d'un compte : PC de B jamais nomme" "PC securite B" non "$activity_a"
    contains "activite d'un compte : valeurs de B jamais montrees" "Trace1823 B" non "$activity_a"
    contains "activite d'un compte : lignes comptees sans etre nommees" 'id="grc-account-activity-items-hidden"' oui "$activity_a"
    contains "activite d'un compte : connexion non detaillee sans le droit du coeur" "192.0.2.24" non "$activity_a"
    expect "activite d'un compte : compte de B refuse" 403 "$(code "$P/accountactivity.php?users_id=$target_b")"
    expect "activite d'un compte : compte inexistant refuse" 403 "$(code "$P/accountactivity.php?users_id=999999999")"
    expect "activite d'un compte : compte en tableau ignore" 200 "$(code "$P/accountactivity.php?users_id%5B%5D=$target_b")"
    expect "activite d'un compte : joindre sans jeton CSRF" 403 "$(attach_a non)"
    ;;
  admin)
    contains "activite d'un compte : super-admin, PC de A" "PC securite A" oui "$activity_a"
    contains "activite d'un compte : super-admin, PC de B" "PC securite B" oui "$activity_a"
    contains "activite d'un compte : super-admin, connexion refusee" "192.0.2.24" oui "$activity_a"
    expect "activite d'un compte : super-admin, compte de B" 200 "$(code "$P/accountactivity.php?users_id=$target_b")"
    expect "activite d'un compte : joindre sans jeton CSRF" 403 "$(attach_a non)"
    expect "activite d'un compte : joindre a l'incident de A" 302 "$(attach_a)"
    contains "activite d'un compte : extrait scelle parmi les preuves de l'incident de A" "activite-iso-enquete-1823-a-" oui \
      "$(tab 'PluginGrcmanagerSecurityIncident' 'GlpiPlugin%5CGrcmanager%5CSecurityIncidentEvidence$1' "$(id incident_A)")"
    ;;
esac
# Le lecteur n'a que la lecture de l'incident : il ne peut rien y joindre.
[ "$ROLE" = reader ] && expect "activite d'un compte : joindre sans droit de modifier l'incident" 403 "$(attach_a)"
# Enqueteur de A (droits du coeur sur les journaux), une seule fois, avec sa propre session.
if [ "$ROLE" = limited ]; then
  jar1823=$(mktemp)
  for try in 1 2 3; do
    t1823=$(curl -s -c "$jar1823" -b "$jar1823" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
    curl -s -o /dev/null -c "$jar1823" -b "$jar1823" --data-urlencode "login_name=iso-enqueteur-1823" \
      --data-urlencode "login_password=$PASSWORD" --data-urlencode "_glpi_csrf_token=$t1823" -d noAUTO=1 "$BASE/front/login.php"
    [ "$(curl -s -o /dev/null -w '%{http_code}' -c "$jar1823" -b "$jar1823" "$BASE/front/central.php")" = 200 ] && break
    sleep 2
  done
  investigation=$(curl -s -c "$jar1823" -b "$jar1823" "$P/accountactivity.php?users_id=$target_a")
  contains "enqueteur de A : PC de A detaille" "PC securite A" oui "$investigation"
  contains "enqueteur de A : valeur de A" "Trace1823 A" oui "$investigation"
  contains "enqueteur de A : PC de B jamais nomme" "PC securite B" non "$investigation"
  contains "enqueteur de A : valeur de B jamais montree" "Trace1823 B" non "$investigation"
  contains "enqueteur de A : ligne de B comptee" 'data-hidden="1"' oui "$investigation"
  contains "enqueteur de A : connexion refusee detaillee" "Failed login for iso-enquete-1823-a from IP 192.0.2.24" oui "$investigation"
  expect "enqueteur de A : compte de B refuse" 403 \
    "$(curl -s -o /dev/null -w '%{http_code}' -c "$jar1823" -b "$jar1823" "$P/accountactivity.php?users_id=$target_b")"
  contains "enqueteur de A : aucun incident a joindre" 'id="grc-account-activity-no-incident"' oui "$investigation"
  rm -f "$jar1823"
fi
