# shellcheck shell=bash
# Issue #1317 : un lien direct vers un onglet d'une fiche du plugin (parametre forcetab) ouvre cet
# onglet, pas l'onglet principal. La page complete demande a Ajax::createTabs() d'activer l'onglet :
# data-bs-target="#tab-<classe, antislashs en _>_<numero>-<aleatoire>", tirets echappes en -.
active_tab() { # page, onglet (classe$numero)
  local tab=${2//\\/%5C}
  body "$P/$1&forcetab=${tab//\$/%24}" | grep -o 'data-bs-target=\\"#tab\\u002D[A-Za-z0-9_]*' | head -1 | sed 's/.*u002D//'
}
case $ROLE in
  admin)
    expect "fiche du risque ouverte sur l'onglet Trajectoire" GlpiPlugin_Grcmanager_RiskTrajectory_1 \
      "$(active_tab "risk.form.php?id=$(id risk)" 'GlpiPlugin\Grcmanager\RiskTrajectory$1')"
    expect "fiche de l'audit ouverte sur l'onglet Grille d'audit" GlpiPlugin_Grcmanager_AuditChecklist_1 \
      "$(active_tab "audit.form.php?id=$(id audit)" 'GlpiPlugin\Grcmanager\AuditChecklist$1')"
    # Onglet inconnu : la fiche s'ouvre normalement, sur son onglet principal.
    expect "fiche du risque, onglet inconnu" GlpiPlugin_Grcmanager_Risk_main \
      "$(active_tab "risk.form.php?id=$(id risk)" 'Inconnu$1')" ;;
esac
