# shellcheck shell=bash
# Issue #1429 : apercu en direct des blocs conditionnels (front/policyconditionpreview.php). Envoi POST
# avec jeton CSRF, droit de lecture des politiques, entite d'apercu limitee a celles de la session ;
# rien n'est ecrit en base. Le texte envoye est echappe dans la reponse.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
PREVIEW="$P/policyconditionpreview.php"
preview_text() { # entite : texte a un bloc reserve a l'entite A, avec une charge piegee
  printf '%s\n' "Intro securite" "[[if entity_tree:$(id a)]]" "<script>alert(1429)</script>" "[[endif]]"
}
# Contenu de la reponse : envoi de formulaire ordinaire (GLPI 11 lit le jeton d'un envoi AJAX dans
# l'en-tete X-Glpi-Csrf-Token, que le navigateur ajoute, pas dans le corps).
preview_page() { curl -s -c "$JAR" -b "$JAR" -H "Sec-Fetch-Site: $(site "$@")" "$@"; }
preview_post() { # outil (code|preview_page), entite, [jeton CSRF : oui|non]
  local token=(-d "_glpi_csrf_token=$(csrf)")
  [ "${3:-oui}" = non ] && token=()
  "$1" --data-urlencode "description=$(preview_text)" -d "entities_id=$2" "${token[@]}" "$PREVIEW"
}
case $ROLE in
  none)
    expect "front/policyconditionpreview.php : sans droit" 403 "$(preview_post code "$(id a)")" ;;
  reader|admin)
    expect "front/policyconditionpreview.php : apercu pour l'entite A" 200 "$(preview_post code "$(id a)")"
    out=$(preview_post preview_page "$(id a)")
    contains "apercu en direct : bloc de l'entite A affiche" 'data-reason="shown"' oui "$out"
    contains "apercu en direct : texte envoye echappe" '<script>alert(1429)' non "$out"
    expect "front/policyconditionpreview.php : sans jeton CSRF" 403 "$(preview_post code "$(id a)" non)"
    expect "front/policyconditionpreview.php : ouverture directe (GET)" 400 "$(code "$PREVIEW")"
    expect "front/policyconditionpreview.php : apercu pour l'entite B" "$([ "$ROLE" = admin ] && echo 200 || echo 403)" \
      "$(preview_post code "$(id b)")" ;;
esac
