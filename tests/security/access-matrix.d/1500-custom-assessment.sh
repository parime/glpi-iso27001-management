# shellcheck shell=bash
# Issue #1500 : creer l'evaluation d'une entite sur un referentiel personnalise exige le droit de
# modifier les referentiels. Fragment charge par tests/security/access-matrix.sh (memes fonctions et
# variables).
case $ROLE in
  none|reader)
    expect "front/customframework.form.php : creer l'evaluation de l'entite" 403 \
      "$(code -d "create_assessment=1&id=$(id custom_framework)&_glpi_csrf_token=$(csrf)" "$P/customframework.form.php")" ;;
esac
