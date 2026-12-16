# shellcheck shell=bash
# Issue #1621 : exclusion d'une CVE du parc (faux positif) depuis Parc > Securite du parc >
# Vulnerabilites du parc, et annulation. Refusees sans le droit de modifier le module et sans jeton
# CSRF ; le filtre « Exclues » demande seulement la lecture de la page. Aucune exclusion n'est
# creee par ce fragment (logiciel inexistant : la saisie est refusee avant tout enregistrement).
# Cadrage par entite : une exclusion appartient a une entite (A ou B, setup.d/1621-exclusion-cve.php) ;
# le gestionnaire limite a A ne voit pas celle de B, ne peut ni l'annuler ni en creer une dans B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
case $ROLE in
  none|reader)
    expect "front/parkvulnerability.php : exclure une CVE sans droit de modifier" 403 \
      "$(code -d "exclude_cve=1&canonical_id=999999&cve_id=CVE-2026-16210&reason=false_positive_version&comment=demo&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    expect "front/parkvulnerability.php : annuler une exclusion sans droit de modifier" 403 \
      "$(code -d "cancel_exclusion=1&exclusion_id=999999&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    ;;
  limited)
    page=$(body "$P/parkvulnerability.php?excluded=1")
    contains "front/parkvulnerability.php : exclusion de l'entite A" 'Exclusion securite A' oui "$page"
    contains "front/parkvulnerability.php : rien de l'exclusion de B" 'Exclusion securite B' non "$page"
    contains "front/parkvulnerability.php : pas de bouton d'annulation pour B" \
      "name=\"exclusion_id\" value=\"$(id park_cve_exclusion_B)\"" non "$page"
    expect "front/parkvulnerability.php : exclure une CVE dans l'entite B" 403 \
      "$(code -d "exclude_cve=1&canonical_id=999999&cve_id=CVE-2026-16210&reason=false_positive_version&comment=demo&entities_id=$(id b)&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    expect "front/parkvulnerability.php : annuler l'exclusion de B" 403 \
      "$(code -d "cancel_exclusion=1&exclusion_id=$(id park_cve_exclusion_B)&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    # Dans A : la saisie est acceptee puis refusee faute de logiciel (aucune exclusion creee).
    expect "front/parkvulnerability.php : exclure une CVE dans l'entite A" 302 \
      "$(code -d "exclude_cve=1&canonical_id=999999&cve_id=CVE-2026-16210&reason=false_positive_version&comment=demo&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/parkvulnerability.php")"
    ;;
  admin)
    page=$(body "$P/parkvulnerability.php?excluded=1")
    contains "front/parkvulnerability.php : filtre des CVE exclues" 'id="grc-cve-exclusions"' oui "$page"
    contains "front/parkvulnerability.php : formulaire d'exclusion" 'name="exclude_cve"' oui "$page"
    contains "front/parkvulnerability.php : exclusion de A (super-admin)" 'Exclusion securite A' oui "$page"
    contains "front/parkvulnerability.php : exclusion de B (super-admin)" 'Exclusion securite B' oui "$page"
    expect "front/parkvulnerability.php : exclure une CVE sans jeton CSRF" 403 \
      "$(code -d "exclude_cve=1&canonical_id=999999&cve_id=CVE-2026-16210&reason=false_positive_version&comment=demo" "$P/parkvulnerability.php")"
    expect "front/parkvulnerability.php : annuler une exclusion sans jeton CSRF" 403 \
      "$(code -d "cancel_exclusion=1&exclusion_id=999999" "$P/parkvulnerability.php")"
    ;;
esac
