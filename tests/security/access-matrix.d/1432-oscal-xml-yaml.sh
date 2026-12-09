# shellcheck shell=bash
# Issue #1432 : catalogues et profils OSCAL en XML et YAML, profils imbriques, dans les blocs
# grc-custom-framework-import et grc-oscal-profile-import de la configuration (onglet frameworks).
# Lecture seule : refuse ; administrateur : apercu d'un catalogue YAML, refus d'une charge XXE sans
# rien lire du fichier vise, apercu d'un profil XML qui importe un profil YAML envoye avec lui.
# Les apercus sont annules : le jeu de donnees n'est pas modifie.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
oscal_yaml_catalog() { # fichier
  cat > "$1" <<'YAML'
catalog:
  uuid: 2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f6a
  metadata:
    title: Referentiel OSCAL YAML fictif
    last-modified: "2026-12-09T08:00:00Z"
    version: "1"
    oscal-version: 1.2.3
  groups:
    - id: grp
      title: Gouvernance
      controls:
        - id: yaml-1
          title: Politique de securite
YAML
}
oscal_xxe_catalog() { # fichier
  cat > "$1" <<'XML'
<?xml version="1.0"?>
<!DOCTYPE catalog [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<catalog xmlns="http://csrc.nist.gov/ns/oscal/1.0" uuid="2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f6a">
  <metadata><title>&xxe;</title><last-modified>2026-12-09T08:00:00Z</last-modified>
    <version>1</version><oscal-version>1.2.3</oscal-version></metadata>
  <group id="grp"><title>&xxe;</title><control id="xxe-1"><title>&xxe;</title></control></group>
</catalog>
XML
}
oscal_nested_profiles() { # profil a appliquer (XML), profil importe (YAML)
  cat > "$1" <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<profile xmlns="http://csrc.nist.gov/ns/oscal/1.0" uuid="8b9c0d1e-2f3a-4b4c-8d5e-6f7a8b9c0d1e">
  <metadata><title>Profil OSCAL XML fictif</title><last-modified>2026-12-09T08:00:00Z</last-modified>
    <version>1</version><oscal-version>1.2.3</oscal-version></metadata>
  <import href="https://example.org/oscal/base-profile.json"><include-all/></import>
</profile>
XML
  cat > "$2" <<'YAML'
profile:
  uuid: 9c0d1e2f-3a4b-4c5d-9e6f-7a8b9c0d1e2f
  metadata:
    title: Profil OSCAL YAML fictif
    last-modified: "2026-12-09T08:00:00Z"
    version: "1"
    oscal-version: 1.2.3
  imports:
    - href: "#6b1f0e3a-2c4d-4e5f-8a9b-0c1d2e3f4a5b"
      include-controls:
        - with-ids:
            - sec-01
YAML
}
oscal_yaml_analyse() { # fichier, nom
  code -F analyse_custom_framework=1 -F "csv_file=@$1;filename=$2" -F "_glpi_csrf_token=$(csrf)" "$P/config.php"
}
oscal_nested_analyse() { # profil, profil importe
  code -F analyse_oscal_profile=1 -F "framework=$(id custom_framework)" \
    -F "profile_file[]=@$1;filename=profile.xml" -F "profile_file[]=@$2;filename=base-profile.yaml" \
    -F "_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|reader)
    yaml_file=$(mktemp); outer_file=$(mktemp); inner_file=$(mktemp)
    oscal_yaml_catalog "$yaml_file"
    oscal_nested_profiles "$outer_file" "$inner_file"
    expect "front/config.php : analyse d'un catalogue OSCAL YAML ($ROLE)" 403 "$(oscal_yaml_analyse "$yaml_file" catalog.yaml)"
    expect "front/config.php : analyse de profils OSCAL imbriques ($ROLE)" 403 \
      "$(oscal_nested_analyse "$outer_file" "$inner_file")"
    rm -f "$yaml_file" "$outer_file" "$inner_file" ;;
  admin)
    yaml_file=$(mktemp); outer_file=$(mktemp); inner_file=$(mktemp)
    oscal_yaml_catalog "$yaml_file"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : un catalogue OSCAL XML ou YAML est accepte" '.yaml,.yml' oui "$page"
    # Nom de fichier sans extension parlante : le YAML est reconnu au contenu.
    expect "front/config.php : analyse d'un catalogue OSCAL YAML" 302 "$(oscal_yaml_analyse "$yaml_file" catalog.txt)"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : apercu du catalogue OSCAL YAML" 'name="confirm_custom_framework"' oui "$page"
    contains "configuration, onglet frameworks : mesure du catalogue OSCAL YAML" 'yaml-1' oui "$page"
    expect "front/config.php : annulation de l'analyse YAML" 302 \
      "$(code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    # Charge XXE : refusee, rien du fichier vise n'est lu ni affiche.
    oscal_xxe_catalog "$yaml_file"
    expect "front/config.php : analyse d'un catalogue OSCAL XML avec entite externe" 302 \
      "$(oscal_yaml_analyse "$yaml_file" catalog.xml)"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : catalogue XXE sans confirmation" 'name="confirm_custom_framework"' non "$page"
    contains "configuration, onglet frameworks : rien du fichier vise par la charge XXE" 'root:x:0:0' non "$page"
    expect "front/config.php : annulation de l'analyse XXE" 302 \
      "$(code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    # Profil XML qui importe un profil YAML envoye avec lui (cite en JSON : meme ressource).
    oscal_nested_profiles "$outer_file" "$inner_file"
    expect "front/config.php : analyse de profils OSCAL imbriques" 302 "$(oscal_nested_analyse "$outer_file" "$inner_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : apercu des profils imbriques" 'name="confirm_oscal_profile"' oui "$page"
    contains "configuration, onglet frameworks : profil importe reconnu" 'base-profile.yaml' oui "$page"
    contains "configuration, onglet frameworks : exigence retenue par les profils imbriques" 'SEC-01' oui "$page"
    expect "front/config.php : annulation de l'analyse des profils imbriques" 302 \
      "$(code -d "cancel_oscal_profile=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    rm -f "$yaml_file" "$outer_file" "$inner_file" ;;
esac
