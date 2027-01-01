# Issue #834 : programme des tests de reprise en CSV (droit de la continuite), responsable d'une competence.
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  none|general)
    expect "front/recoveryprogramme.export.php : sans droit" 403 "$(code "$P/recoveryprogramme.export.php")" ;;
  *)
    expect "front/recoveryprogramme.export.php" 200 "$(code "$P/recoveryprogramme.export.php")" ;;
esac
case $ROLE in
  admin)
    contains "competence : champ du responsable" 'name="users_id_owner"' oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CCompetence' 'GlpiPlugin%5CGrcmanager%5CCompetence%24main' "$(id competence_A)")" ;;
esac
