# shellcheck shell=bash
# Issue #1359 : inventaire Ansible des ordinateurs a mettre a jour, telecharge depuis la page des
# vulnerabilites du parc. Lecture seulement : refuse sans le droit du plugin, sans jeton CSRF ; le
# fichier ne contient que des sections et des noms d'hotes, jamais de page HTML.
# Fragment charge par tests/security/access-matrix.sh.
case $ROLE in
  none)
    expect "front/parkvulnerability.php : inventaire Ansible sans droit" 403 \
      "$(code -d "export_ansible=1&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    ;;
  admin)
    expect "front/parkvulnerability.php : inventaire Ansible sans jeton CSRF" 403 \
      "$(code -d "export_ansible=1" "$P/parkvulnerability.php")"
    inventory=$(curl -s -c "$JAR" -b "$JAR" -d "export_ansible=1&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")
    contains "inventaire Ansible : pas de page HTML" "<html" non "$inventory"
    ;;
esac
