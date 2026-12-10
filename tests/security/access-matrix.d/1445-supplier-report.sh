# shellcheck shell=bash
# Issue #1445 : signalement de risques et d'incidents par les fournisseurs (desactive par defaut).
# File de tri front/supplierreport.php (lecture des risques fournisseurs, entites de la session ;
# liens et decisions avec le droit de creer et modifier les risques fournisseurs), onglet de la
# fiche Fournisseur, reglage de la configuration. Page publique front/supplierreport.public.php (sans
# session) testee une fois (super-admin) : fonction desactivee (404), jeton absent, faux, expire ou
# revoque refuse, en-tetes de securite, CSRF, champs bornes, fournisseur fixe par le lien, aucune
# creation sans clic, texte echappe, limitation de debit.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
Q="$BASE/plugins/grcmanager/front/supplierreport.php"
readable "front/supplierreport.php"
SEE_QUEUE=200; SEE_TAB=oui; CREATE_A=403; CREATE_B=403; DECIDE_B=403; CONFIG=403; SEE_REPORT_B=non
case $ROLE in
  none|general) SEE_QUEUE=403; SEE_TAB=non ;;
  limited) CREATE_A=302 ;;
  admin) CREATE_A=302; CREATE_B=302; DECIDE_B=302; CONFIG=302; SEE_REPORT_B=oui ;;
esac
case $ROLE in
  general|limited) expect "front/supplierreport.php : file de tri" $SEE_QUEUE "$(code "$Q")" ;;
esac
if [ "$SEE_QUEUE" = 200 ]; then
  queue=$(body "$Q?status=all")
  contains "file de tri : signalement de A" "Signalement fournisseur A" oui "$queue"
  contains "file de tri : signalement de B (autre entite)" "Signalement fournisseur B" $SEE_REPORT_B "$queue"
  contains "file de tri : avertissement (declaration, pas une preuve)" "grc-supplierreport-row" oui "$queue"
fi
report_tab=$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierReport$1' "$(id supplier_tab)")
contains "fiche Fournisseur, onglet Signalements : affiche avec le droit des risques fournisseurs" \
  'id="grc-supplier-report-tab"' $SEE_TAB "$report_tab"
contains "fiche Fournisseur, onglet Signalements : bouton Creer un lien" \
  'id="grc-supplier-report-create"' "$([ "$CREATE_A" = 302 ] && echo oui || echo non)" "$report_tab"
expect "creer un lien pour le fournisseur de A" $CREATE_A \
  "$(code -d "create_link=1&days=3&max_uses=2&suppliers_id=$(id supplier_tab)&_glpi_csrf_token=$(csrf)" "$Q")"
expect "creer un lien pour le fournisseur de B" $CREATE_B \
  "$(code -d "create_link=1&days=3&max_uses=2&suppliers_id=$(id supplier_report_B)&_glpi_csrf_token=$(csrf)" "$Q")"
expect "creer un lien sans jeton CSRF" 403 "$(code -d "create_link=1&suppliers_id=$(id supplier_tab)" "$Q")"
expect "trier le signalement de B (autre entite)" $DECIDE_B \
  "$(code -d "decide=rejected&decision_comment=Motif&id=$(id supplier_report_B_report)&_glpi_csrf_token=$(csrf)" "$Q")"
case $ROLE in
  none|general|reader)
    expect "trier le signalement de A sans le droit de creer les risques fournisseurs" 403 \
      "$(code -d "decide=risk_created&id=$(id supplier_report_A_report)&_glpi_csrf_token=$(csrf)" "$Q")" ;;
esac
expect "configuration, General : regler le signalement par les fournisseurs" $CONFIG \
  "$(code -d "update_supplier_report_config=1&supplier_report_enabled=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"

if [ "$ROLE" = admin ]; then
  S="$BASE/plugins/grcmanager/front/supplierreport.public.php"
  RJAR=$(mktemp)
  rcode() { curl -s -o /dev/null -w '%{http_code}' -c "$RJAR" -b "$RJAR" -H "Sec-Fetch-Site: $(site "$@")" "$@"; }
  rbody() { curl -s -c "$RJAR" -b "$RJAR" "$@"; }
  rtoken() { rbody "$S?t=$1" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }
  zeros=$(printf '0%.0s' $(seq 64))
  token_a=$(id portal_token_report_A)
  expect "signalement public : sans jeton" 404 "$(rcode "$S")"
  expect "signalement public : jeton mal forme" 404 "$(rcode "$S?t=abc")"
  expect "signalement public : jeton inconnu au bon format" 404 "$(rcode "$S?t=$zeros")"
  expect "signalement public : jeton expire" 410 "$(rcode "$S?t=$(id portal_token_report_expired)")"
  expect "signalement public : jeton revoque" 410 "$(rcode "$S?t=$(id portal_token_report_revoked)")"
  headers=$(curl -s -D - -o /dev/null -c "$RJAR" -b "$RJAR" "$S?t=$token_a")
  contains "signalement public : politique de securite du contenu" "default-src 'none'" oui "$headers"
  contains "signalement public : pas de cache" "no-store" oui "$headers"
  contains "signalement public : pas d'indexation" "X-Robots-Tag: noindex" oui "$headers"
  contains "signalement public : pas d'affichage dans un cadre" "X-Frame-Options: DENY" oui "$headers"
  page=$(rbody "$S?t=$token_a")
  contains "signalement public : formulaire" 'id="grc-report-form"' oui "$page"
  contains "signalement public : ni nom du fournisseur" "Fournisseur onglet securite" non "$page"
  contains "signalement public : ni entite" "Securite ISO A" non "$page"
  contains "signalement public : aucune piece jointe" 'type="file"' non "$page"
  expect "signalement public : envoi sans jeton CSRF" 403 \
    "$(rcode -d "t=$token_a&kind=risk&name=x&description=y" "$S")"
  expect "signalement public : type inconnu" 422 \
    "$(rcode --data-urlencode "_glpi_csrf_token=$(rtoken "$token_a")" -d "t=$token_a&kind=evidence&name=x&description=y" "$S")"
  long=$(printf 'x%.0s' $(seq 5001))
  expect "signalement public : description trop longue" 422 \
    "$(rcode --data-urlencode "_glpi_csrf_token=$(rtoken "$token_a")" -d "t=$token_a&kind=risk&name=x&description=$long" "$S")"
  sent=$(rbody -w '\n%{http_code}' --data-urlencode "_glpi_csrf_token=$(rtoken "$token_a")" \
    -d "t=$token_a&kind=incident&name=Signalement+public+1445&suppliers_id=$(id supplier_report_B)&entities_id=999" \
    --data-urlencode "description=<script>alert(1445)</script>" "$S")
  expect "signalement public : envoi" 200 "$(tail -n 1 <<< "$sent")"
  contains "signalement public : accuse de reception" "grc-report-sent" oui "$sent"
  # Rattachement fixe par le lien : le signalement va au fournisseur de A, pas a celui du formulaire.
  queue_a=$(body "$Q?status=all&suppliers_id=$(id supplier_tab)")
  contains "tri : signalement recu chez le fournisseur du lien" "Signalement public 1445" oui "$queue_a"
  contains "tri : texte du fournisseur echappe" "&lt;script&gt;alert(1445)" oui "$queue_a"
  contains "tri : aucune balise executee" "<script>alert(1445)" non "$queue_a"
  contains "tri : signalement a trier, rien de cree" "decide" oui "$queue_a"
  contains "tri : rien chez le fournisseur du formulaire" "Signalement public 1445" non \
    "$(body "$Q?status=all&suppliers_id=$(id supplier_report_B)")"
  # Fonction desactivee : la page publique n'existe plus (404), puis reactivee.
  code -d "update_supplier_report_config=1&_glpi_csrf_token=$(csrf)" "$P/config.php" > /dev/null
  expect "signalement public : fonction desactivee" 404 "$(rcode "$S?t=$token_a")"
  expect "file de tri : fonction desactivee" 404 "$(code "$Q")"
  code -d "update_supplier_report_config=1&supplier_report_enabled=1&_glpi_csrf_token=$(csrf)" "$P/config.php" > /dev/null
  # Limitation de debit par jeton (dernier test : ce lien reste ensuite bloque pour la fenetre).
  last=""
  for _ in $(seq 1 45); do last=$(rcode "$S?t=$(id portal_token_report_rate)"); done
  expect "signalement public : limitation de debit par jeton" 429 "$last"
  rm -f "$RJAR"
fi
