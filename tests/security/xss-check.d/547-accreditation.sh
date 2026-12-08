# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #547 : nom, perimetre, autorite et reserves pieges d'un dossier d'homologation.
check "front/accreditation.php (homologations)"        "$P/accreditation.php"
check "front/accreditation.form.php (fiche piegee)"    "$P/accreditation.form.php?id=$(xid accreditation_xss)"
check "onglet Contenu du dossier"                       "$(tab 'GlpiPlugin%5CGrcmanager%5CAccreditation' 'GlpiPlugin%5CGrcmanager%5CAccreditation$1' "$(xid accreditation_xss)")"
check "onglet Decision du dossier"                      "$(tab 'GlpiPlugin%5CGrcmanager%5CAccreditation' 'GlpiPlugin%5CGrcmanager%5CAccreditation$2' "$(xid accreditation_xss)")"
check "onglet Homologation de l'application"            "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAccreditation$1' "$(id appliance_A)")"
