# shellcheck shell=bash
# Issue #874 : page de confiance. Côté GLPI (front/trustcenter.php) : lecture avec le droit général
# du plugin, dans les entités de la session ; publier, ajouter, accorder ou révoquer un lien exige le
# droit de modifier, sur un objet de ses entités ; jeton CSRF vérifié ; réglage réservé à qui a aussi
# le droit de configuration de GLPI. Page publique (front/trustcenter.public.php, sans session) :
# seuls les éléments publiés ; un élément réservé n'est ouvert qu'avec un lien actif de son entité ;
# lien absent, faux, expiré ou révoqué refusé ; pas d'identifiant à énumérer ; en-têtes de sécurité ;
# lecture seule ; limitation de débit ; page introuvable une fois désactivée. La page publique ne
# dépend pas du profil : testée une fois (super-admin), après les profils comptés en base.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
T=$P/trustcenter.php
readable front/trustcenter.php
case $ROLE in
  limited|general) expect "front/trustcenter.php : gestionnaire" 200 "$(code "$T")" ;;
esac
see_a=oui; [ "$ROLE" = none ] && see_a=non
trust_page=$(curl -s -c "$JAR" -b "$JAR" "$T")
contains "page de confiance : element de A" "Certificat public securite A" $see_a "$trust_page"
contains "page de confiance : element de B" "Document reserve securite B" $SEE_B "$trust_page"
contains "page de confiance : aucun jeton en clair" "$(id portal_token_trust_A)" non "$trust_page"
expect "publier sans jeton CSRF" 403 "$(code -d "publish=1&id=$(id trust_draft_A)" "$T")"
publish_a=403 publish_b=403 grant=403 config=403
# Profil general : droit de modifier, mais compté en base avec les profils sans droit et lecteur (rien
# n'y est créé) : publier oui, ajouter ou accorder n'est pas testé pour lui.
case $ROLE in
  limited) publish_a=302; grant=302 ;;
  general) publish_a=302; grant= ;;
  admin)   publish_a=302; publish_b=302; grant=302; config=302 ;;
esac
expect "publier un element de A" $publish_a \
  "$(code -d "publish=1&id=$(id trust_draft_A)&_glpi_csrf_token=$(csrf)" "$T")"
expect "retirer de la page un element de A" $publish_a \
  "$(code -d "unpublish=1&id=$(id trust_draft_A)&_glpi_csrf_token=$(csrf)" "$T")"
expect "retirer de la page un element de B" $publish_b \
  "$(code -d "unpublish=1&id=$(id trust_reserved_B)&_glpi_csrf_token=$(csrf)" "$T")"
[ $publish_b = 302 ] && code -d "publish=1&id=$(id trust_reserved_B)&_glpi_csrf_token=$(csrf)" "$T" > /dev/null
if [ -n "$grant" ]; then
  expect "ajouter un element" "$grant" \
    "$(code -d "add_item=1&kind=certificate&name=Ajout+matrice+securite&_glpi_csrf_token=$(csrf)" "$T")"
  expect "accorder un lien d'acces" "$grant" \
    "$(code -d "grant_token=1&name=Client+matrice+securite&days=2&_glpi_csrf_token=$(csrf)" "$T")"
fi
case $ROLE in
  limited|reader|none|general)
    expect "revoquer le lien de B" 403 \
      "$(code -d "revoke_token=1&id=$(id portal_token_trust_B_id)&_glpi_csrf_token=$(csrf)" "$T")" ;;
esac
expect "regler la page de confiance" $config \
  "$(code -d "update_trust_center=1&trust_center_enabled=1&trust_center_title=Page+de+confiance+securite&_glpi_csrf_token=$(csrf)" "$P/config.php")"

if [ "$ROLE" = admin ]; then
  S=$P/trustcenter.public.php
  # Session anonyme : aucun cookie de la session du super-admin.
  pcode() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
  pbody() { curl -s "$@"; }
  zeros=$(printf '0%.0s' $(seq 64))
  token_a=$(id portal_token_trust_A)
  token_b=$(id portal_token_trust_B)
  key_a=$(id trust_key_A)
  key_b=$(id trust_key_B)
  headers=$(curl -s -D - -o /dev/null "$S")
  contains "page publique : politique de securite du contenu" "default-src 'none'" oui "$headers"
  contains "page publique : pas d'affichage dans un cadre" "X-Frame-Options: DENY" oui "$headers"
  contains "page publique : pas de referent" "Referrer-Policy: no-referrer" oui "$headers"
  contains "page publique : pas d'indexation" "X-Robots-Tag: noindex" oui "$headers"
  page=$(pbody "$S")
  expect "page publique sans lien" 200 "$(pcode "$S")"
  contains "page publique : element public" "Certificat public securite A" oui "$page"
  contains "page publique : element reserve seulement nomme" "Document reserve securite A" oui "$page"
  contains "page publique : pas de telechargement reserve" "$key_a" non "$page"
  contains "page publique : element non publie absent" "Element non publie securite A" non "$page"
  contains "page publique : ni entite" "Securite ISO A" non "$page"
  contains "page publique : ni nom du document GLPI" "Rapport de test d intrusion" non "$page"
  # Envoi refusé : par GLPI 11 (jeton CSRF absent, 403) ou par la page (lecture seule, 405).
  post=$(pcode -d "t=$token_a" "$S")
  case $post in 403|405) post=refuse ;; esac
  expect "page publique : envoi refuse (lecture seule)" refuse "$post"
  expect "page publique : lien mal forme" 404 "$(pcode "$S?t=abc")"
  expect "page publique : lien inconnu au bon format" 404 "$(pcode "$S?t=$zeros")"
  expect "page publique : lien expire" 410 "$(pcode "$S?t=$(id portal_token_trust_expired)")"
  expect "page publique : lien revoque" 410 "$(pcode "$S?t=$(id portal_token_trust_revoked)")"
  expect "telechargement reserve sans lien" 404 "$(pcode "$S?d=$key_a")"
  expect "telechargement par identifiant" 404 "$(pcode "$S?d=$(id trust_reserved_A)&t=$token_a")"
  expect "telechargement d'une cle inconnue" 404 "$(pcode "$S?d=$(printf '0%.0s' $(seq 32))&t=$token_a")"
  expect "telechargement de B avec le lien de A" 404 "$(pcode "$S?d=$key_b&t=$token_a")"
  expect "telechargement de A avec le lien revoque" 410 \
    "$(pcode "$S?d=$key_a&t=$(id portal_token_trust_revoked)")"
  download=$(curl -s -D - -o /dev/null "$S?d=$key_a&t=$token_a")
  contains "telechargement de A avec le lien de A" "200" oui "$(head -1 <<< "$download")"
  contains "telechargement : piece jointe" "Content-Disposition: attachment" oui "$download"
  page_a=$(pbody "$S?t=$token_a")
  contains "lien de A : element reserve ouvert" "$key_a" oui "$page_a"
  contains "lien de A : element reserve de B ferme" "$key_b" non "$page_a"
  contains "lien de A : jamais le jeton de B" "$token_b" non "$page_a"
  page_b=$(pbody "$S?t=$token_b")
  contains "lien de B : element reserve de A ferme" "$key_a" non "$page_b"
  # Consultations journalisées, visibles côté GLPI.
  trust_page=$(curl -s -c "$JAR" -b "$JAR" "$T")
  contains "consultations : lien de A" "grc-trust-center-access-list" oui "$trust_page"
  contains "consultations : destinataire" "Client fictif securite A" oui "$trust_page"
  # Limitation de débit par lien (ce lien reste ensuite bloqué pour la fenêtre).
  last=""
  for _ in $(seq 1 65); do last=$(pcode "$S?t=$(id portal_token_trust_rate)"); done
  expect "page publique : limitation de debit par lien" 429 "$last"
  # Désactivée : introuvable, même avec un lien actif ; puis rouverte pour la suite.
  expect "desactiver la page de confiance" 302 \
    "$(code -d "update_trust_center=1&trust_center_title=Page+de+confiance+securite&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "page publique desactivee" 404 "$(pcode "$S?t=$token_a")"
  expect "telechargement, page desactivee" 404 "$(pcode "$S?d=$key_a&t=$token_a")"
  code -d "update_trust_center=1&trust_center_enabled=1&trust_center_title=Page+de+confiance+securite&_glpi_csrf_token=$(csrf)" \
    "$P/config.php" > /dev/null
fi
