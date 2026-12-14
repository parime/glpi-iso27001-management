# shellcheck shell=bash
# Issue #1529 (lot C) : objets communs filtres par norme. Le super-admin active ISO 27001, ISO 9001
# et le RGPD, puis trois profils d'une seule norme ouvrent chacun leur session :
# - iso-qualite (audits + ISO 9001) : l'audit qualite s'ouvre, l'audit SMSI est refuse, la liste ne
#   montre que le sien ; il ne peut pas rattacher un audit a une norme qu'il n'a pas ;
# - iso-smsi (audits + SMSI) : l'inverse ;
# - iso-dpo (RGPD seul) : registre des traitements ouvert, audits refuses.
# Enregistrement des normes : front/itemstandard.form.php (session, CSRF, droit de modifier l'objet).
# Le reglage du jeu de donnees (SMSI et RGPD) est remis a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = admin ]; then
  standards_of() {
    local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    code -d "$data" "$P/config.php"
  }
  expect "normes actives : SMSI, ISO 9001 et RGPD" 302 "$(standards_of iso27001 iso9001 gdpr)"
  standards_admin_jar=$JAR
  JAR=$(mktemp)

  expect "profil qualite seul : connexion" 0 "$(section_only_login iso-qualite; echo $?)"
  expect "profil qualite seul : audit qualite" 200 "$(code "$P/audit.form.php?id=$(id audit_quality)")"
  expect "profil qualite seul : audit SMSI refuse" 403 "$(code "$P/audit.form.php?id=$(id audit_isms)")"
  list=$(body "$P/audit.php")
  contains "profil qualite seul : liste avec l'audit qualite" "Audit qualite 1529" oui "$list"
  contains "profil qualite seul : liste sans l'audit SMSI" "Audit SMSI 1529" non "$list"
  expect "profil qualite seul : rattacher l'audit SMSI refuse" 403 \
    "$(code -d "update_standards=1&itemtype=GlpiPlugin%5CGrcmanager%5CAudit&items_id=$(id audit_isms)&standards%5B%5D=iso9001&_glpi_csrf_token=$(csrf)" "$P/itemstandard.form.php")"
  # Le SMSI coche dans la requete est ignore : le profil SMSI reste refuse sur l'audit qualite (plus bas).
  expect "profil qualite seul : enregistrer les normes de l'audit qualite" 302 \
    "$(code -d "update_standards=1&itemtype=GlpiPlugin%5CGrcmanager%5CAudit&items_id=$(id audit_quality)&standards%5B%5D=iso9001&standards%5B%5D=iso27001&_glpi_csrf_token=$(csrf)" "$P/itemstandard.form.php")"

  expect "profil SMSI seul : connexion" 0 "$(section_only_login iso-smsi; echo $?)"
  expect "profil SMSI seul : audit SMSI" 200 "$(code "$P/audit.form.php?id=$(id audit_isms)")"
  expect "profil SMSI seul : audit qualite refuse" 403 "$(code "$P/audit.form.php?id=$(id audit_quality)")"
  contains "profil SMSI seul : liste sans l'audit qualite" "Audit qualite 1529" non "$(body "$P/audit.php")"

  expect "profil DPO seul : connexion" 0 "$(section_only_login iso-dpo; echo $?)"
  expect "profil DPO seul : registre des traitements" 200 "$(code "$P/processingactivity.php")"
  expect "profil DPO seul : audits refuses" 403 "$(code "$P/audit.php")"

  rm -f "$JAR"
  JAR=$standards_admin_jar
  expect "normes actives : SMSI et RGPD remis" 302 "$(standards_of iso27001 gdpr)"
fi
