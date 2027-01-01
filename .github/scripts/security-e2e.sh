#!/usr/bin/env bash
# Tests de securite de bout en bout, communs aux jobs GLPI 11 et GLPI 12 (issue #980) : avant, la
# matrice d'acces et le test XSS ne tournaient que sur GLPI 11.
#
# Usage : security-e2e.sh matrix|matrix-limited|matrix-admin|xss|js|edit|old-urls|a11y|everyday|purge [url GLPI]
#   matrix : matrice de controle d'acces (profils limites a une entite, puis super-admin). La CI la lance
#            en deux moities, dans deux jobs, chacun sur sa propre instance :
#   matrix-limited : gestionnaire de l'entite A, puis profils sans droit, lecteur et general, en
#            parallele (sessions separees), entre deux comptages des lignes de chaque table
#   matrix-admin   : gestionnaire de l'entite A, puis super-admin. Le gestionnaire passe dans les deux
#            moities : des controles des autres profils portent sur ce qu'il a ecrit (reponse du canal
#            d'alerte, lue sans jamais son nom), et seraient sans objet sans lui.
#   xss    : charge piegee dans chaque champ texte libre, aucune page ne la restitue sans echappement
#   js     : erreurs JavaScript et boites de dialogue dans Chromium (tests/security/js-errors.py), dans
#            l'image Playwright officielle : Playwright n'installe pas Chromium sur le runner Ubuntu 26.04
#   a11y   : accessibilite (tests/security/a11y-check.py, axe-core) sur des pages cles, en theme clair
#            puis sombre (palette darker) : aucune violation grave des regles deja corrigees (#663)
#   edit   : scenarios d'edition dans Chromium (tests/security/edit-scenarios.py), sur le jeu de donnees
#   old-urls : anciennes adresses et anciennes ancres de la configuration redirigees vers leur
#            nouvelle place (tests/security/old-urls.py, liste old-urls.txt, issue #1050)
#   everyday : usage courant (tests/security/everyday-use.py) : aucun lien propose a un compte limite ne
#            mene a un refus, aucun formulaire mal rempli (texte trop long, nombre enorme, date impossible)
#            ne finit en page d'erreur. Sans navigateur, les trois controles en parallele.
#   purge  : purge du jeu de donnees (tests/security/purge.php), puis nouvelle creation
# Variables : GLPI_CONTAINER (conteneur GLPI, par defaut « glpi ») ; BROWSER_SHARDS (js, a11y et
# old-urls : nombre de navigateurs lances en parallele, chacun sur sa tranche de pages, 3 par defaut).
set -euo pipefail
STEP=$1 BASE=${2:-http://localhost:8080} C=${GLPI_CONTAINER:-glpi}
# Image officielle Playwright Python, epinglee par digest : Chromium et ses bibliotheques ; le paquet
# Python playwright (meme version) s'installe au lancement, l'image ne l'inclut pas.
PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright/python:v1.57.0-noble@sha256:3de745b23fc4b33fccbcb3f592ee52dd5c80ce79f19f839c825ce23364e403c1
# Script PHP des donnees de test (setup.php, purge.php) : rend sa derniere ligne (JSON). S'il echoue, le
# journal donne le script, son mode, sa sortie et l'erreur que GLPI ecrit dans le journal du conteneur.
data_script() { # script, arguments...
  local out rc=0
  out=$(docker exec -u www-data "$C" php "/var/www/glpi/plugins/grcmanager/tests/security/$1" "${@:2}") || rc=$?
  if [ "$rc" -ne 0 ]; then
    {
      echo "::error::$1 ${2:-} a echoue (code $rc), voir l'erreur ci-dessous"
      tail -n 20 <<< "$out" | cut -c1-1000
      docker logs "$C" --tail 400 2>&1 | grep -A 8 -E 'CRITICAL|Uncaught|Fatal error' | tail -n 30 | cut -c1-1000 || true
    } >&2
    return "$rc"
  fi
  tail -1 <<< "$out"
}
setup() { data_script setup.php "$@"; }
# Lance un script Python dans l'image Playwright : browser <script> <arguments...>
# Le navigateur partage le reseau du conteneur GLPI et l'ouvre a l'adresse http://localhost, celle que
# GLPI connait (url_base) : avec le port publie 8080, les redirections de GLPI vers http://localhost
# (port 80) echouaient (ERR_CONNECTION_REFUSED).
BROWSER_BASE=${BROWSER_BASE:-http://localhost}
browser() {
  docker run --rm -e BROWSER_SHARD --network "container:$C" --ipc=host -v "$PWD:/w:ro" -w /w "$PLAYWRIGHT_IMAGE" \
    sh -c 'pip install --quiet --disable-pip-version-check playwright==1.57.0 && exec python "$@"' sh "$@"
}
# Lance des commandes en parallele, affiche leurs journaux l'un apres l'autre, puis echoue si l'une
# d'elles a echoue : parallel <fonction> <argument>..., une execution de la fonction par argument.
parallel() {
  local fn=$1 dir st=0 i pids=() a; shift
  [ $# -gt 0 ] || { echo "::error::aucune commande a lancer en parallele"; return 1; }
  dir=$(mktemp -d)
  for a in "$@"; do
    ( "$fn" "$a" ) > "$dir/${#pids[@]}" 2>&1 &
    pids+=($!)
  done
  for i in "${!pids[@]}"; do
    wait "${pids[$i]}" || st=1
    cat "$dir/$i"
  done
  rm -rf "$dir"
  return $st
}
# Le meme script sur toutes ses pages, reparties entre BROWSER_SHARDS navigateurs (une session chacun).
SHARDS=${BROWSER_SHARDS:-3}
sharded() {
  local args=("$@") list=() i
  one_shard() { BROWSER_SHARD=$1 browser "${args[@]}"; }
  for i in $(seq 1 "$SHARDS"); do list+=("$i/$SHARDS"); done
  parallel one_shard "${list[@]}"
}
# Les identifiants du jeu de donnees passent par un fichier : en argument, leur JSON depassait la
# limite d'un argument sous Linux (128 Kio, « Argument list too long ») a mesure que le jeu grandit.
# Identifiants sans les listes de pages par rubrique (cles « *_pages »), lues seulement par les
# fragments de la matrice d'acces : xss et edit passent le JSON en argument (docker exec, docker run),
# limite a 128 Kio par argument sous Linux. slim est une fonction : aucun exec, aucune limite.
slim() { jq -c 'with_entries(select(.key | endswith("_pages") | not))' <<< "$1"; }
matrix() {
  local f; f=$(mktemp)
  printf '%s' "$4" > "$f"
  bash tests/security/access-matrix.sh "$BASE" "$1" "$2" "$3" "@$f" "${@:5}" || { rm -f "$f"; return 1; }
  rm -f "$f"
}

# Jeu de donnees de la matrice, dans $ids : cree, puis recree pour verifier qu'il se relance.
matrix_data() {
  # bin/console tourne en root dans les jobs : rend files/ a Apache (www-data).
  docker exec -u root "$C" chown -R www-data:www-data /var/glpi/files
  ids=$(setup); echo "$ids"
  # Issue #1002 : le jeu de donnees se relance sans erreur et sans doublon sur une base deja
  # utilisee : memes identifiants (hors liens du portail fournisseur, recrees a chaque passage) et
  # meme nombre de lignes dans chaque table du plugin.
  counts_first=$(setup counts)
  ids_again=$(setup) || { echo "::error::setup.php echoue a la deuxieme execution sur la meme base"; exit 1; }
  same='with_entries(select(.key | startswith("portal_token_") | not))'
  [ "$(jq -S "$same" <<< "$ids")" = "$(jq -S "$same" <<< "$ids_again")" ] \
    || { echo "::error::setup.php relance ne retrouve pas les memes objets"; diff <(jq -S "$same" <<< "$ids") <(jq -S "$same" <<< "$ids_again") || true; exit 1; }
  counts_again=$(setup counts)
  [ "$counts_first" = "$counts_again" ] \
    || { echo "::error::setup.php relance a cree des doublons"; diff <(jq -S . <<< "$counts_first") <(jq -S . <<< "$counts_again") || true; exit 1; }
  echo "OK  jeu de donnees relance sans erreur ni doublon"
  # La deuxieme execution recree les liens du portail fournisseur : ce sont eux qui sont valides.
  ids=$ids_again
}
# Gestionnaire de l'entite A, seul profil limite qui ecrit, et effets de ses enregistrements en base.
matrix_manager() {
  matrix limited iso-gestionnaire 'Secrev#2026' "$ids"
  links=$(setup risk-links "$(jq -r .risk <<< "$ids")")
  jq -e --arg b "Computer:$(jq -r .computer_B <<< "$ids")" 'index($b) != null' <<< "$links" > /dev/null \
    || { echo "::error::enregistrer le risque a efface le lien vers un actif invisible pour l'utilisateur : $links"; exit 1; }
  approvers=$(setup soa-approvers)
  jq -e --argjson me "$(jq -r .manager <<< "$ids")" '.approvers | index($me) == null' <<< "$approvers" > /dev/null \
    || { echo "::error::le demandeur s'est designe approbateur de sa propre SoA : $approvers"; exit 1; }
  echo "OK  liens du risque conserves ($links), demandeur absent des approbateurs ($approvers)"
  # Issue #375 : enregistrer le traitement de A ne retire pas l'ordinateur de B, invisible pour lui.
  plinks=$(setup processing-links "$(jq -r .processing_A <<< "$ids")")
  jq -e --arg b "Computer:$(jq -r .computer_B <<< "$ids")" --arg a "Computer:$(jq -r .computer_A <<< "$ids")" \
    'index($b) != null and index($a) != null' <<< "$plinks" > /dev/null \
    || { echo "::error::enregistrer le traitement a modifie un lien vers un actif invisible pour l'utilisateur : $plinks"; exit 1; }
  echo "OK  liens du traitement conserves ($plinks)"
}
matrix_read_only() {
  # Issue #1472 : aucune tache planifiee ne tourne pendant le passage des profils sans droit ou en
  # lecture. Le conteneur GLPI les lance de lui-meme : l'alerte « competencegaps » ou la photo
  # mensuelle de maturite, ecrites par une tache, etaient imputees au profil en cours. Les taches
  # sont remises en attente a la fin, meme en cas d'echec.
  crons=$(setup crons-off) || { echo "::error::impossible de suspendre les taches planifiees"; exit 1; }
  trap 'setup crons-on "$crons" > /dev/null || true' EXIT
  echo "Taches planifiees suspendues pendant le comptage : $crons"
  counts_before=$(setup counts)
  # Aucun de ces trois profils n'ecrit de donnee du SMSI : ils passent en parallele, chacun avec sa session.
  read_only_profile() {
    case $1 in
      none)    matrix none iso-sans-droit 'Secrev#2026' "$ids" ;;
      reader)  matrix reader iso-lecteur 'Secrev#2026' "$ids" ;;
      # Registres sensibles : droit general du SMSI sans le droit dedie.
      general) matrix general iso-general 'Secrev#2026' "$ids" ;;
    esac
  }
  parallel read_only_profile none reader general || exit 1
  counts_after=$(setup counts)
  setup crons-on "$crons" > /dev/null; trap - EXIT
  # Issue #1079 : le fragment 877 tourne desormais pour ces profils ; chacun y regle son propre
  # recapitulatif par e-mail (une ligne par utilisateur dans personaldigests), ouvert a toute
  # session par conception (#877). Ce n'est pas une donnee du SMSI : la table est hors comparaison.
  # La photo mensuelle de maturite (maturitysnapshots), ecrite par la seule tache « maturitysnapshot »,
  # est de nouveau comparee : les taches sont suspendues pendant le comptage (issue #1472).
  # Issue #876 : chaque appel au serveur MCP (front/mcp.php, fragment 876-mcp) compte les appels du
  # jeton et les echecs de l'adresse IP dans mcpthrottles : compteurs de limitation de debit, pas une
  # donnee du SMSI ; la table est hors comparaison.
  own='del(.glpi_plugin_grcmanager_personaldigests)'
  own="$own | del(.glpi_plugin_grcmanager_mcpthrottles)"
  counts_before=$(jq -cS "$own" <<< "$counts_before"); counts_after=$(jq -cS "$own" <<< "$counts_after")
  [ "$counts_before" = "$counts_after" ] || { echo "::error::un profil sans droit ou en lecture seule a cree ou supprime des donnees"; echo "avant : $counts_before"; echo "apres : $counts_after"; exit 1; }
  echo "OK  aucune ligne creee ni supprimee par les profils sans droit et lecteur"
}
matrix_admin() { matrix admin glpi glpi "$ids"; }

case $STEP in
  matrix) matrix_data; matrix_manager; matrix_read_only; matrix_admin ;;
  matrix-limited) matrix_data; matrix_manager; matrix_read_only ;;
  matrix-admin) matrix_data; matrix_manager; matrix_admin ;;
  xss)
    ids=$(slim "$(setup)")
    xss=$(setup xss "$ids")
    bash tests/security/xss-check.sh "$BASE" "$ids" "$xss"
    ;;
  js) sharded tests/security/js-errors.py "$BROWSER_BASE" front ;;
  edit) browser tests/security/edit-scenarios.py "$BROWSER_BASE" "$(slim "$(setup)")" ;;
  # Issue #1050 : anciennes adresses et anciennes ancres de la configuration, en super-admin puis
  # en lecteur de l'entite A (jeu de donnees de setup.php).
  old-urls)
    setup > /dev/null
    sharded tests/security/old-urls.py "$BROWSER_BASE" glpi:glpi 'iso-lecteur:Secrev#2026'
    ;;
  a11y)
    # Issue #663 : la palette est lue a la connexion ; celle par defaut est rendue au compte a la fin.
    palette() { docker exec -u www-data "$C" php /var/www/glpi/plugins/grcmanager/tests/security/a11y-palette.php glpi "$1"; }
    st=0
    for p in default darker; do
      palette "$p"
      sharded tests/security/a11y-check.py "$BROWSER_BASE" "$p" || st=1
    done
    palette default
    exit $st
    ;;
  everyday)
    setup > /dev/null
    everyday() { python3 tests/security/everyday-use.py "$BASE" "${1%% *}" "${1#* }"; }
    parallel everyday 'links iso-gestionnaire:Secrev#2026' 'links iso-lecteur:Secrev#2026' 'forms glpi:glpi'
    ;;
  purge)
    # Issue #1002 : la purge retire le jeu de donnees (entites, comptes, profils), puis setup.php le
    # recree sans erreur.
    purge() { data_script purge.php "$@"; }
    purge
    left=$(purge --dry-run)
    jq -e '(.glpi_entities // 0) == 0 and (.glpi_users // 0) == 0 and (.glpi_profiles // 0) == 0' <<< "$left" > /dev/null       || { echo "::error::la purge laisse des donnees de test : $left"; exit 1; }
    setup > /dev/null || { echo "::error::setup.php echoue apres la purge"; exit 1; }
    echo "OK  jeu de donnees purge puis recree"
    ;;
  *) echo "usage : $0 matrix|matrix-limited|matrix-admin|xss|js|edit|old-urls|a11y|everyday|purge [url]" >&2; exit 2 ;;
esac
