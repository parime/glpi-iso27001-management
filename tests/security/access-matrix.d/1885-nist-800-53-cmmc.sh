# shellcheck shell=bash
# Issue #1885 : registres NIST SP 800-53 et CMMC (sous-pages de Reglementations). Lecture avec le droit
# de la rubrique ; ecriture avec le droit de mise a jour, dans l'entite affichee seulement ; jeton CSRF
# verifie par GLPI. Jeu de donnees : setup.d/1885-nist-800-53-cmmc.php.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/nist80053register.php
readable front/cmmcregister.php
expect "front/nist80053register.form.php : ouverte directement (GET)" 400 "$(code "$P/nist80053register.form.php")"
expect "front/cmmcregister.form.php : ouverte directement (GET)" 400 "$(code "$P/cmmcregister.form.php")"

cmmc_save_1885() { # <entite> <texte>
  code -d "entities_id=$1&code=AC.L1-b.1.i&status=non_compliant&comment=$2&save=1&_glpi_csrf_token=$(csrf)" \
    "$P/cmmcregister.form.php"
}
nist_save_1885() {
  code -d "entities_id=$(id entity_1885_A)&code=AC-1&status=compliant&save=1&_glpi_csrf_token=$(csrf)" \
    "$P/nist80053register.form.php"
}

expect "front/cmmcregister.form.php : evaluation sans jeton CSRF" 403 \
  "$(code -d "entities_id=$(id entity_1885_A)&code=AC.L1-b.1.i&status=compliant&save=1" "$P/cmmcregister.form.php")"
cmmc_page_1885=$(curl -s -c "$JAR" -b "$JAR" "$P/cmmcregister.php")
contains "registre CMMC : jamais l'evaluation de B" "Evaluation CMMC fictive B" non "$cmmc_page_1885"

case $ROLE in
  none)
    expect "front/cmmcregister.export.php : sans droit" 403 "$(code "$P/cmmcregister.export.php")"
    expect "front/nist80053register.export.php : sans droit" 403 "$(code "$P/nist80053register.export.php")"
    expect "front/cmmcregister.form.php : sans droit" 403 "$(cmmc_save_1885 "$(id entity_1885_A)" X)"
    expect "front/nist80053register.form.php : sans droit" 403 "$(nist_save_1885)"
    ;;
  reader)
    expect "front/cmmcregister.export.php : lecture" 200 "$(code "$P/cmmcregister.export.php")"
    expect "front/nist80053register.export.php : lecture" 200 "$(code "$P/nist80053register.export.php")"
    contains "registre CMMC : evaluation de A" "Evaluation CMMC fictive A" oui "$cmmc_page_1885"
    contains "registre CMMC : aucun formulaire en lecture" 'name="save_family"' non "$cmmc_page_1885"
    expect "front/cmmcregister.form.php : lecture seule" 403 "$(cmmc_save_1885 "$(id entity_1885_A)" X)"
    expect "front/nist80053register.form.php : lecture seule" 403 "$(nist_save_1885)"
    ;;
  limited|general)
    expect "front/cmmcregister.export.php : $ROLE" 200 "$(code "$P/cmmcregister.export.php")"
    contains "registre CMMC : evaluation de A" "Evaluation CMMC fictive A" oui "$cmmc_page_1885"
    contains "registre CMMC : formulaire de la famille" 'name="save_family"' oui "$cmmc_page_1885"
    expect "front/cmmcregister.form.php : envoi pour l'entite B" 302 "$(cmmc_save_1885 "$(id entity_1885_B)" Forge1885)"
    contains "registre CMMC : rien d'ecrit" "Forge1885" non "$(curl -s -c "$JAR" -b "$JAR" "$P/cmmcregister.php")"
    expect "front/nist80053register.form.php : mesure inconnue sans catalogue" 302 "$(nist_save_1885)"
    ;;
  admin)
    expect "front/cmmcregister.export.php : super-admin" 200 "$(code "$P/cmmcregister.export.php")"
    expect "front/nist80053register.export.php : super-admin" 200 "$(code "$P/nist80053register.export.php")"
    contains "registre CMMC : avertissement affiche" 'id="grc-us-cui"' oui "$cmmc_page_1885"
    contains "registre CMMC : exigence inconnue sans formulaire" 'id="grc-us-form"' non \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/cmmcregister.php?code=AC.L2-9.9.9")"
    contains "registre SP 800-53 : aide sans catalogue" 'id="grc-us-nist-empty"' oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/nist80053register.php")"
    ;;
esac
