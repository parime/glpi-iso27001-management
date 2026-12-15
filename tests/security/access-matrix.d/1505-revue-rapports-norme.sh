# shellcheck shell=bash
# Issue #1505 (lot 3) : rapports par norme. Le super-admin active ISO 27001, ISO 9001 et le RGPD,
# puis :
# - super-admin : le stock d'ecarts pour ISO 9001 rend l'ecart qualite et l'ecart libre, pas celui
#   du SMSI ; sans norme choisie, il les rend tous ; une norme inactive est refusee (403) sur les
#   trois rapports ;
# - iso-amel-qualite (ISO 9001 seule) : le SMSI demande est refuse (403) sur les trois rapports ;
#   ISO 9001 s'ouvre sans l'ecart du SMSI.
# Le reglage du jeu de donnees (SMSI et RGPD) est remis a la fin ; les rattachements sont remis par
# setup.d/1505-revue-rapports-norme.php au passage suivant.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = admin ]; then
  reports_standards() {
    local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    code -d "$data" "$P/config.php"
  }
  expect "rapports par norme : normes actives SMSI, ISO 9001 et RGPD" 302 \
    "$(reports_standards iso27001 iso9001 gdpr)"

  page=$(body "$P/gapstock.php?standard=iso9001")
  contains "rapports par norme, admin : ecart qualite pour ISO 9001" "Ecart qualite 1505 securite" oui "$page"
  contains "rapports par norme, admin : ecart libre pour ISO 9001" "Ecart libre 1505 securite" oui "$page"
  contains "rapports par norme, admin : pas d'ecart SMSI pour ISO 9001" "Ecart SMSI 1505 securite" non "$page"
  contains "rapports par norme, admin : choix de la norme propose" 'id="grc-standard-choice"' oui "$page"
  contains "rapports par norme, admin : sans norme choisie, ecart SMSI" "Ecart SMSI 1505 securite" oui \
    "$(body "$P/gapstock.php")"
  expect "rapports par norme, admin : stock d'ecarts, norme inactive refusee" 403 \
    "$(code "$P/gapstock.php?standard=iso14001")"
  expect "rapports par norme, admin : preparation, norme inconnue refusee" 403 \
    "$(code "$P/certificationreadiness.php?standard=inconnue")"
  expect "rapports par norme, admin : preparation ISO 9001" 200 \
    "$(code "$P/certificationreadiness.php?standard=iso9001")"
  expect "rapports par norme, admin : programme d'audit, norme inactive refusee" 403 \
    "$(code "$P/audit.report.php?standard=iso14001")"
  reports_admin_jar=$JAR
  JAR=$(mktemp)

  expect "rapports par norme, profil qualite : connexion" 0 "$(section_only_login iso-amel-qualite; echo $?)"
  expect "rapports par norme, profil qualite : stock d'ecarts du SMSI refuse" 403 \
    "$(code "$P/gapstock.php?standard=iso27001")"
  expect "rapports par norme, profil qualite : preparation du SMSI refusee" 403 \
    "$(code "$P/certificationreadiness.php?standard=iso27001")"
  expect "rapports par norme, profil qualite : programme d'audit du SMSI refuse" 403 \
    "$(code "$P/audit.report.php?standard=iso27001")"
  page=$(body "$P/gapstock.php?standard=iso9001")
  contains "rapports par norme, profil qualite : ecart qualite" "Ecart qualite 1505 securite" oui "$page"
  contains "rapports par norme, profil qualite : pas d'ecart SMSI" "Ecart SMSI 1505 securite" non "$page"
  contains "rapports par norme, profil qualite : pas d'ecart SMSI sans choix" "Ecart SMSI 1505 securite" non \
    "$(body "$P/gapstock.php")"

  rm -f "$JAR"
  JAR=$reports_admin_jar
  expect "rapports par norme : normes actives SMSI et RGPD remises" 302 "$(reports_standards iso27001 gdpr)"
fi
