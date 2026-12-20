# shellcheck shell=bash
# Issue #1646 : profils de sauvegarde attendus (configuration, onglet Parc) et leurs ecarts sur la
# page de couverture des sauvegardes. Sans droit : rien ; en lecture : profils affiches sans
# formulaire, enregistrement refuse ; gestionnaire : enregistrement avec jeton CSRF.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none)
    expect "front/config.php : profils de sauvegarde sans droit" 403 \
      "$(code -d "save_backup_profiles=1&backup_profiles[0][name]=Profil+securite&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  reader)
    page=$(body "$P/config.php?tab=assets")
    contains "configuration, Parc : profils de sauvegarde affiches en lecture" 'id="grc-backup-profiles-config"' oui "$page"
    contains "configuration, Parc : profils de sauvegarde non modifiables en lecture" 'name="save_backup_profiles"' non "$page"
    expect "front/config.php : profils de sauvegarde en lecture seule" 403 \
      "$(code -d "save_backup_profiles=1&backup_profiles[0][name]=Profil+securite&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    contains "front/backupcoverage.php : cadre des profils attendus" 'id="grc-backup-profiles"' oui \
      "$(body "$P/backupcoverage.php")" ;;
  limited|admin)
    contains "configuration, Parc : profils de sauvegarde modifiables" 'name="save_backup_profiles"' oui \
      "$(body "$P/config.php?tab=assets")"
    expect "front/config.php : profils de sauvegarde sans jeton CSRF" 403 \
      "$(code -d "save_backup_profiles=1&backup_profiles[0][name]=Profil+securite" "$P/config.php")" ;;
esac
