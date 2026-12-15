# shellcheck shell=bash
# Issue #1592 : les autres lecteurs des objets communs suivent les normes de la session. Le
# super-admin active ISO 27001, ISO 9001 et le RGPD, puis les profils d'une seule norme ouvrent
# leur session (fragment setup.d/1592-normes-lecteurs.php) :
# - iso-qualite : Mon espace montre l'audit qualite dont il est l'auditeur, pas l'audit SMSI ;
#   le rapport PDF du programme d'audit (front/audit.report.php) reste servi ;
# - iso-smsi : le rapport PDF du programme d'audit est servi ;
# - iso-dpo : Mon espace s'ouvre sans aucun des deux audits, le rapport d'audit est refuse.
# Le reglage du jeu de donnees (SMSI et RGPD) est remis a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = admin ]; then
  readers_standards() {
    local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    code -d "$data" "$P/config.php"
  }
  expect "lecteurs : normes actives SMSI, ISO 9001 et RGPD" 302 "$(readers_standards iso27001 iso9001 gdpr)"
  readers_admin_jar=$JAR
  JAR=$(mktemp)

  expect "lecteurs, profil qualite seul : connexion" 0 "$(section_only_login iso-qualite; echo $?)"
  space=$(body "$P/myspace.php")
  contains "lecteurs, profil qualite seul : Mon espace avec l'audit qualite" "Audit qualite 1592" oui "$space"
  contains "lecteurs, profil qualite seul : Mon espace sans l'audit SMSI" "Audit SMSI 1592" non "$space"
  expect "lecteurs, profil qualite seul : front/audit.report.php" 200 "$(code "$P/audit.report.php")"

  expect "lecteurs, profil SMSI seul : connexion" 0 "$(section_only_login iso-smsi; echo $?)"
  expect "lecteurs, profil SMSI seul : front/audit.report.php" 200 "$(code "$P/audit.report.php")"

  expect "lecteurs, profil DPO seul : connexion" 0 "$(section_only_login iso-dpo; echo $?)"
  space=$(body "$P/myspace.php")
  contains "lecteurs, profil DPO seul : Mon espace sans l'audit qualite" "Audit qualite 1592" non "$space"
  contains "lecteurs, profil DPO seul : Mon espace sans l'audit SMSI" "Audit SMSI 1592" non "$space"
  expect "lecteurs, profil DPO seul : rapport d'audit refuse" 403 "$(code "$P/audit.report.php")"

  rm -f "$JAR"
  JAR=$readers_admin_jar
  expect "lecteurs : normes actives SMSI et RGPD remises" 302 "$(readers_standards iso27001 gdpr)"
fi
