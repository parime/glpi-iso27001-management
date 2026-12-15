# shellcheck shell=bash
# Issue #1505 (lot 2) : option de recherche « Normes », aide de la liste des obligations et action
# massive « Rattacher a une norme ». Le super-admin active ISO 27001, ISO 9001 et le RGPD, puis :
# - iso-org-qualite (ISO 9001 seule) : la recherche sur le SMSI ne rend rien, celle sur ISO 9001
#   rend sa fiche, « sans rattachement » la fiche libre ; l'action massive est refusee pour le SMSI
#   (norme non accessible) et sur la fiche SMSI (invisible), appliquee pour ISO 9001 ;
# - iso-org-smsi (SMSI seul) : verifie que les refus n'ont rien change.
# Le reglage du jeu de donnees (SMSI et RGPD) est remis a la fin ; les rattachements sont remis
# par setup.d/1505-filtre-norme.php au passage suivant.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = admin ]; then
  filter_standards() {
    local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    code -d "$data" "$P/config.php"
  }
  filter_search() { # <valeur> <type de recherche>
    local c="criteria%5B0%5D"
    body "$P/complianceobligation.php?$c%5Bfield%5D=1505&$c%5Bsearchtype%5D=${2:-equals}&$c%5Bvalue%5D=$1"
  }
  filter_massive() { # <id> <norme> <add|remove>
    local data="massiveaction=1&action=link_standard&action_name=x"
    data="$data&processor=GlpiPlugin%5CGrcmanager%5CItemStandardTab"
    data="$data&items%5BGlpiPlugin%5CGrcmanager%5CComplianceObligation%5D%5B$1%5D=$1"
    data="$data&standard=$2&operation=$3&_glpi_csrf_token=$(csrf)"
    code -d "$data" "$BASE/front/massiveaction.php"
  }
  filter_tab() { # <id> : onglet « Normes » de l'obligation
    tab "GlpiPlugin%5CGrcmanager%5CComplianceObligation" "GlpiPlugin%5CGrcmanager%5CItemStandardTab%241" "$1"
  }
  expect "filtre norme : normes actives SMSI, ISO 9001 et RGPD" 302 "$(filter_standards iso27001 iso9001 gdpr)"
  filter_admin_jar=$JAR
  JAR=$(mktemp)

  expect "filtre norme, profil qualite : connexion" 0 "$(section_only_login iso-org-qualite; echo $?)"
  list=$(body "$P/complianceobligation.php")
  contains "filtre norme, profil qualite : aide de la liste des obligations" "grc-help-complianceobligation" oui "$list"
  list=$(filter_search iso9001)
  contains "filtre norme, profil qualite : ISO 9001 rend sa fiche" "Filtre norme qualite 1505" oui "$list"
  contains "filtre norme, profil qualite : ISO 9001 sans la fiche libre" "Filtre norme libre 1505" non "$list"
  list=$(filter_search none)
  contains "filtre norme, profil qualite : sans rattachement rend la fiche libre" "Filtre norme libre 1505" oui "$list"
  contains "filtre norme, profil qualite : sans rattachement sans ISO 9001" "Filtre norme qualite 1505" non "$list"
  list=$(filter_search iso27001)
  contains "filtre norme, profil qualite : SMSI non accessible, rien" "Filtre norme " non "$list"
  list=$(filter_search iso9001 notequals)
  contains "filtre norme, profil qualite : n'est pas ISO 9001 garde le perimetre" "Filtre norme SMSI 1505" non "$list"
  contains "filtre norme, profil qualite : n'est pas ISO 9001 rend la fiche libre" "Filtre norme libre 1505" oui "$list"

  filter_massive "$(id filter_free_1505)" iso27001 add >/dev/null
  filter_massive "$(id filter_isms_1505)" iso9001 add >/dev/null
  filter_massive "$(id filter_quality_1505)" iso9001 remove >/dev/null
  filter_massive "$(id filter_free_1505)" iso9001 add >/dev/null
  contains "filtre norme, profil qualite : action massive ISO 9001 appliquee" 'value="iso9001" checked' oui \
    "$(filter_tab "$(id filter_free_1505)")"
  contains "filtre norme, profil qualite : derniere norme non retiree" 'value="iso9001" checked' oui \
    "$(filter_tab "$(id filter_quality_1505)")"

  expect "filtre norme, profil SMSI : connexion" 0 "$(section_only_login iso-org-smsi; echo $?)"
  contains "filtre norme, profil SMSI : SMSI non ajoute par le profil qualite" 'value="iso27001" checked' non \
    "$(filter_tab "$(id filter_free_1505)")"
  contains "filtre norme, profil SMSI : fiche SMSI non rattachee a ISO 9001" "bg-secondary-subtle" non \
    "$(filter_tab "$(id filter_isms_1505)")"
  contains "filtre norme, profil SMSI : fiche SMSI toujours SMSI" 'value="iso27001" checked' oui \
    "$(filter_tab "$(id filter_isms_1505)")"

  rm -f "$JAR"
  JAR=$filter_admin_jar
  expect "filtre norme : normes actives SMSI et RGPD remises" 302 "$(filter_standards iso27001 gdpr)"
fi
