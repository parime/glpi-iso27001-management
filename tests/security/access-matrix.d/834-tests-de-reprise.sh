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
      "$(body "$P/competence.form.php?id=$(id competence_A)")" ;;
esac
