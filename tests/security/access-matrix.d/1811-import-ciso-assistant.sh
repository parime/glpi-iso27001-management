# shellcheck shell=bash
# Issue #1811 : import d'une bibliothèque CISO Assistant (YAML) dans le bloc grc-custom-framework-import
# de la configuration (onglet frameworks). Lecture seule : refuse ; administrateur : apercu d'une
# bibliotheque fictive avec sa licence, nom d'exigence piege echappe, YAML malveillant (objet PHP,
# balise personnalisee) refuse sans apercu. Les apercus sont annules : le jeu de donnees n'est pas modifie.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
ciso_library() { # fichier, nom de l'exigence (YAML entre guillemets simples)
  cat > "$1" <<YAML
urn: urn:example:risk:library:securite-fictive
locale: en
ref_id: SECURITE-FICTIVE
name: Bibliotheque CISO fictive securite
copyright: Licence fictive CC BY 4.0 securite
version: 1
provider: Editeur fictif
objects:
  framework:
    urn: urn:example:risk:framework:securite-fictive
    ref_id: SECURITE-FICTIVE
    name: Bibliotheque CISO fictive securite
    requirement_nodes:
      - urn: urn:example:risk:req_node:securite-fictive:gov
        assessable: false
        ref_id: GOV
        name: Gouvernance
      - urn: urn:example:risk:req_node:securite-fictive:gov-1
        assessable: true
        parent_urn: urn:example:risk:req_node:securite-fictive:gov
        ref_id: CISO-SEC-1
        name: $2
YAML
}
ciso_analyse() { # fichier
  code -F analyse_custom_framework=1 -F "csv_file=@$1;filename=library.yaml" -F "_glpi_csrf_token=$(csrf)" "$P/config.php"
}
ciso_cancel() {
  code -d "cancel_custom_framework=1&_glpi_csrf_token=$(csrf)" "$P/config.php"
}
case $ROLE in
  none|reader)
    ciso_file=$(mktemp)
    ciso_library "$ciso_file" "'Politique'"
    expect "front/config.php : analyse d'une bibliotheque CISO Assistant ($ROLE)" 403 "$(ciso_analyse "$ciso_file")"
    rm -f "$ciso_file" ;;
  admin)
    ciso_file=$(mktemp)
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : champ de la correspondance CISO Assistant" 'name="mapping_file"' oui "$page"
    # Bibliotheque fictive : apercu, licence affichee, nom piege restitue echappe.
    ciso_library "$ciso_file" "'<script>alert(\"ciso-1811\")</script>'"
    expect "front/config.php : analyse d'une bibliotheque CISO Assistant" 302 "$(ciso_analyse "$ciso_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : apercu de la bibliotheque CISO Assistant" 'name="confirm_custom_framework"' oui "$page"
    contains "configuration, onglet frameworks : exigence de la bibliotheque" 'CISO-SEC-1' oui "$page"
    contains "configuration, onglet frameworks : licence de la bibliotheque affichee" 'Licence fictive CC BY 4.0 securite' oui "$page"
    contains "configuration, onglet frameworks : nom d'exigence piege non interprete" '<script>alert("ciso-1811")' non "$page"
    contains "configuration, onglet frameworks : nom d'exigence piege echappe" '&lt;script&gt;' oui "$page"
    expect "front/config.php : annulation de l'analyse CISO Assistant" 302 "$(ciso_cancel)"
    # YAML malveillant (objet PHP) : refuse, aucun apercu a confirmer.
    ciso_library "$ciso_file" "!php/object 'O:8:\"stdClass\":0:{}'"
    expect "front/config.php : analyse d'une bibliotheque avec objet PHP" 302 "$(ciso_analyse "$ciso_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : objet PHP refuse" 'name="confirm_custom_framework"' non "$page"
    expect "front/config.php : annulation de l'analyse refusee" 302 "$(ciso_cancel)"
    # Balise personnalisee : refusee de meme.
    ciso_library "$ciso_file" "!custom 'Politique'"
    expect "front/config.php : analyse d'une bibliotheque avec balise personnalisee" 302 "$(ciso_analyse "$ciso_file")"
    page=$(body "$P/config.php?tab=frameworks")
    contains "configuration, onglet frameworks : balise personnalisee refusee" 'name="confirm_custom_framework"' non "$page"
    expect "front/config.php : annulation de l'analyse refusee (balise)" 302 "$(ciso_cancel)"
    rm -f "$ciso_file" ;;
esac
