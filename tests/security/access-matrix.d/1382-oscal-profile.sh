# shellcheck shell=bash
# Issue #1382 : application d'un profil OSCAL 1.2.3 (JSON) a un referentiel personnalise, dans le bloc
# grc-oscal-profile-import de la configuration (onglet frameworks). Lecture seule : refuse ;
# administrateur : apercu d'un profil valide, aucune application d'un profil invalide. L'apercu est
# annule : le jeu de donnees n'est pas modifie.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
oscal_profile() { # fichier, identifiant retenu
  jq -n --arg id "$2" '{profile: {
    uuid: "3c2b1a09-8f7e-4d6c-9b5a-4e3d2c1b0a9f",
    metadata: {title: "Profil OSCAL fictif", "last-modified": "2026-12-08T09:30:00Z", version: "1",
      "oscal-version": "1.2.3"},
    imports: [{href: "#6b1f0e3a-2c4d-4e5f-8a9b-0c1d2e3f4a5b", "include-controls": [{"with-ids": [$id]}]}],
    modify: {"set-parameters": [{"param-id": "sec-01_prm_1", values: ["tous les ans"]}]}}}' > "$1"
}
oscal_profile_analyse() { # fichier
  code -F analyse_oscal_profile=1 -F "framework=$(id custom_framework)" \
    -F "profile_file=@$1;filename=profile.json" -F "_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|reader)
    profile_file=$(mktemp)
    oscal_profile "$profile_file" sec-01
    expect "front/config.php : analyse d'un profil OSCAL ($ROLE)" 403 "$(oscal_profile_analyse "$profile_file")"
    expect "front/config.php : application d'un profil OSCAL ($ROLE)" 403 \
      "$(code -d "confirm_oscal_profile=1&import_token=x&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    rm -f "$profile_file" ;;
  admin)
    profile_file=$(mktemp)
    oscal_profile "$profile_file" sec-01
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : bloc d'application d'un profil OSCAL" 'name="analyse_oscal_profile"' oui "$page"
    expect "front/config.php : analyse d'un profil OSCAL" 302 "$(oscal_profile_analyse "$profile_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : apercu du profil OSCAL" 'name="confirm_oscal_profile"' oui "$page"
    contains "configuration, onglet frameworks : exigence retenue par le profil" 'SEC-01' oui "$page"
    expect "front/config.php : annulation de l'analyse du profil" 302 \
      "$(code -d "cancel_oscal_profile=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    # Identifiant hors du schema du NIST : profil refuse, rien a appliquer.
    oscal_profile "$profile_file" "1 identifiant invalide"
    expect "front/config.php : analyse d'un profil OSCAL invalide" 302 "$(oscal_profile_analyse "$profile_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : profil OSCAL invalide sans application" \
      'name="confirm_oscal_profile"' non "$page"
    expect "front/config.php : annulation de l'analyse du profil refuse" 302 \
      "$(code -d "cancel_oscal_profile=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    rm -f "$profile_file" ;;
esac
