# shellcheck shell=bash
# Issue #1505 (lot 1) : parties interessees et obligations legales filtrees par norme. Le
# super-admin active ISO 27001, ISO 9001 et le RGPD, puis deux profils de la rubrique de
# l'organisation ouvrent leur session (fragment setup.d/1505-normes-contexte.php) :
# - iso-org-qualite (ISO 9001 seule) : la partie et l'obligation sans rattachement s'ouvrent, celles
#   du SMSI sont refusees et absentes des listes ; rattacher l'obligation SMSI est refuse ;
# - iso-org-smsi (SMSI seul) : tout s'ouvre.
# Le reglage du jeu de donnees (SMSI et RGPD) est remis a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = admin ]; then
  context_standards() {
    local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    code -d "$data" "$P/config.php"
  }
  expect "contexte : normes actives SMSI, ISO 9001 et RGPD" 302 "$(context_standards iso27001 iso9001 gdpr)"
  context_admin_jar=$JAR
  JAR=$(mktemp)

  expect "contexte, profil qualite : connexion" 0 "$(section_only_login iso-org-qualite; echo $?)"
  expect "contexte, profil qualite : partie commune" 200 "$(code "$P/contextitem.form.php?id=$(id party_free_1505)")"
  expect "contexte, profil qualite : partie SMSI refusee" 403 \
    "$(code "$P/contextitem.form.php?id=$(id party_isms_1505)")"
  list=$(body "$P/contextitem.php")
  contains "contexte, profil qualite : liste avec la partie commune" "Partie commune 1505" oui "$list"
  contains "contexte, profil qualite : liste sans la partie SMSI" "Partie SMSI 1505" non "$list"
  expect "contexte, profil qualite : obligation commune" 200 \
    "$(code "$P/complianceobligation.form.php?id=$(id obligation_free_1505)")"
  expect "contexte, profil qualite : obligation SMSI refusee" 403 \
    "$(code "$P/complianceobligation.form.php?id=$(id obligation_isms_1505)")"
  list=$(body "$P/complianceobligation.php")
  contains "contexte, profil qualite : liste avec l'obligation commune" "Obligation commune 1505" oui "$list"
  contains "contexte, profil qualite : liste sans l'obligation SMSI" "Obligation SMSI 1505" non "$list"
  attach="update_standards=1&itemtype=GlpiPlugin%5CGrcmanager%5CComplianceObligation"
  attach="$attach&items_id=$(id obligation_isms_1505)&standards%5B%5D=iso9001&_glpi_csrf_token=$(csrf)"
  expect "contexte, profil qualite : rattacher l'obligation SMSI refuse" 403 \
    "$(code -d "$attach" "$P/itemstandard.form.php")"

  expect "contexte, profil SMSI : connexion" 0 "$(section_only_login iso-org-smsi; echo $?)"
  expect "contexte, profil SMSI : partie SMSI" 200 "$(code "$P/contextitem.form.php?id=$(id party_isms_1505)")"
  expect "contexte, profil SMSI : partie commune" 200 "$(code "$P/contextitem.form.php?id=$(id party_free_1505)")"
  expect "contexte, profil SMSI : obligation SMSI" 200 \
    "$(code "$P/complianceobligation.form.php?id=$(id obligation_isms_1505)")"
  contains "contexte, profil SMSI : liste avec l'obligation SMSI" "Obligation SMSI 1505" oui \
    "$(body "$P/complianceobligation.php")"

  rm -f "$JAR"
  JAR=$context_admin_jar
  expect "contexte : normes actives SMSI et RGPD remises" 302 "$(context_standards iso27001 gdpr)"
fi
