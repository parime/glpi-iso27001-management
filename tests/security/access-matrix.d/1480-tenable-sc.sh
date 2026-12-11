# shellcheck shell=bash
# Issue #1480 : connecteur Tenable Security Center en lecture seule. Lire maintenant : droits de la
# page des rapports de scanners (lecture du plugin et des ordinateurs) et modification du plugin, par
# front/tenablesc.form.php (POST seulement, jeton CSRF). Reglages : onglet Connecteurs (modification
# du plugin). Sur l'instance de test, le connecteur n'est pas regle : la lecture revient a la page
# precedente (302) sans rien appeler.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
tsc_post() { # donnees
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/tenablesc.form.php"
}
case $ROLE in
  none)
    expect "front/tenablesc.form.php : lire sans droit" 403 "$(tsc_post "read_now=1")"
    ;;
  reader)
    expect "front/tenablesc.form.php : lire en lecture seule" 403 "$(tsc_post "read_now=1")"
    expect "front/config.php : reglage Tenable Security Center en lecture seule" 403 \
      "$(code -d "save_tenablesc=1&tenablesc_url=https://securitycenter.example.test&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  limited)
    expect "front/tenablesc.form.php : lire sans jeton CSRF" 403 \
      "$(code -d "read_now=1" "$P/tenablesc.form.php")"
    ;;
  admin)
    expect "front/tenablesc.form.php : ouverte sans formulaire" 400 "$(code "$P/tenablesc.form.php")"
    expect "front/tenablesc.form.php : lire (connecteur non regle)" 302 "$(tsc_post "read_now=1")"
    contains "front/config.php?tab=connectors : reglage Tenable Security Center" 'name="tenablesc_url"' oui \
      "$(body "$P/config.php?tab=connectors")"
    ;;
esac
