# shellcheck shell=bash
# Issue #1531 : norme RGPD desactivable. Le super-admin desactive le RGPD (normes actives : SMSI
# seul), verifie que les pages du RGPD sont refusees avec le message et le lien vers le reglage, que
# les pages du SMSI restent ouvertes, puis remet le reglage du jeu de donnees (SMSI et RGPD).
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  admin)
    standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "normes actives : SMSI seul" 302 "$(standards iso27001)"
    for page in processingactivity.php processingactivity.import.php datasubjectrequest.php databreach.php \
      transferassessment.php subprocessor.php datadisclosure.php \
      "processingactivity.form.php?id=$(id processing_A)"; do
      expect "RGPD inactif : $page refusee" 403 "$(code "$P/$page")"
    done
    contains "RGPD inactif : message avec le lien vers le reglage" 'grc-active-standards-config' oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/processingactivity.php")"
    expect "RGPD inactif : accueil de la rubrique Vie privee refuse" 403 "$(code "$P/section.php?section=privacy")"
    expect "RGPD inactif : registre des risques toujours ouvert" 200 "$(code "$P/risk.php")"
    contains "RGPD inactif : droit RGPD absent de l'onglet des profils" 'plugin_grcmanager_gdpr' non \
      "$(tab Profile 'GlpiPlugin%5CGrcmanager%5CProfile$1' 4)"
    expect "normes actives : SMSI et RGPD remis" 302 "$(standards iso27001 gdpr)"
    expect "RGPD actif : registre des traitements ouvert" 200 "$(code "$P/processingactivity.php")"
    contains "RGPD actif : droit RGPD dans l'onglet des profils" 'plugin_grcmanager_gdpr' oui \
      "$(tab Profile 'GlpiPlugin%5CGrcmanager%5CProfile$1' 4)" ;;
esac
