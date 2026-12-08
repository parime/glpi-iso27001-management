# shellcheck shell=bash
# Issue #1369 : import d'un catalogue OSCAL 1.2.3 (JSON) en referentiel personnalise, dans le bloc
# grc-custom-framework-import de la configuration (onglet frameworks). Lecture seule : refuse ;
# administrateur : apercu d'un catalogue valide, aucun import possible d'un catalogue invalide.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
oscal_catalog() { # fichier, identifiant de la mesure
  jq -n --arg id "$2" '{catalog: {
    uuid: "6b1f0e3a-2c4d-4e5f-8a9b-0c1d2e3f4a5b",
    metadata: {title: "Referentiel OSCAL fictif", "last-modified": "2026-12-08T09:30:00Z", version: "1",
      "oscal-version": "1.2.3"},
    groups: [{id: "grp", title: "Gouvernance", controls: [{id: $id, title: "Politique de securite",
      links: [{href: "#a.5.1", rel: "related"}]}]}]}}' > "$1"
}
oscal_analyse() { # fichier
  code -F analyse_custom_framework=1 -F "csv_file=@$1;filename=catalog.json" -F "_glpi_csrf_token=$(csrf)" \
    "$P/config.php"
}
case $ROLE in
  none|reader)
    oscal_file=$(mktemp)
    oscal_catalog "$oscal_file" grp-1
    expect "front/config.php : analyse d'un catalogue OSCAL ($ROLE)" 403 "$(oscal_analyse "$oscal_file")"
    rm -f "$oscal_file" ;;
  admin)
    oscal_file=$(mktemp)
    oscal_catalog "$oscal_file" grp-1
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : un catalogue OSCAL est accepte" 'application/json' oui "$page"
    expect "front/config.php : analyse d'un catalogue OSCAL" 302 "$(oscal_analyse "$oscal_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : apercu du catalogue OSCAL" 'name="confirm_custom_framework"' oui "$page"
    contains "configuration, onglet frameworks : mesure du catalogue OSCAL" 'grp-1' oui "$page"
    expect "front/config.php : annulation de l'analyse OSCAL" 302 \
      "$(code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    # Identifiant hors du schema du NIST : catalogue refuse, rien a confirmer.
    oscal_catalog "$oscal_file" "1 identifiant invalide"
    expect "front/config.php : analyse d'un catalogue OSCAL invalide" 302 "$(oscal_analyse "$oscal_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : catalogue OSCAL invalide sans confirmation" \
      'name="confirm_custom_framework"' non "$page"
    expect "front/config.php : annulation de l'analyse refusee" 302 \
      "$(code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    rm -f "$oscal_file" ;;
esac
