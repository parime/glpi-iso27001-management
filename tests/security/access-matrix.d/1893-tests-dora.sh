# shellcheck shell=bash
# Issue #1893 : programme de tests DORA (front/doratest.php) et TLPT (front/doratlpt.php).
# - programme : droit de la rubrique Reglementations, entites de la session ; ecriture avec le droit de creer ou
#   de modifier, jeton CSRF verifie par GLPI ; constats refuses sur la fiche d'une autre entite ;
# - TLPT : droit dedie, donne par le jeu de donnees au seul gestionnaire de A (profil limited) ; tous les autres,
#   super-admin compris, sont refuses, et rien ailleurs ne leur dit qu'un TLPT existe.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/doratest.php
see_dora=oui; [ "$ROLE" = none ] && see_dora=non
dora_list=$(curl -s -c "$JAR" -b "$JAR" "$P/doratest.php")
contains "programme DORA : test de A" "Test DORA fictif securite A" $see_dora "$dora_list"
contains "programme DORA : test de B" "Test DORA fictif securite B" $SEE_B "$dora_list"
dora_a=200; [ "$ROLE" = none ] && dora_a=403
expect "front/doratest.form.php : test de A" $dora_a "$(code "$P/doratest.form.php?id=$(id doratest_A)")"
expect "front/doratest.form.php : test de B (autre entite)" $DENY "$(code "$P/doratest.form.php?id=$(id doratest_B)")"
contains "onglet Constats du test de A" "grc-dora-findings" $see_dora \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDoraTest' 'GlpiPlugin%5CGrcmanager%5CDoraTestFindings$1' "$(id doratest_A)")"
contains "onglet Constats du test de B" "grc-dora-findings" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CDoraTest' 'GlpiPlugin%5CGrcmanager%5CDoraTestFindings$1' "$(id doratest_B)")"

expect "front/doratest.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&planned_date=2026-05-01&entities_id=$(id a)" "$P/doratest.form.php")"
expect "front/doratest.php : reprise du programme sans jeton CSRF" 403 \
  "$(code -d "copy_programme=1&programme_year=2090" "$P/doratest.php")"
expect "front/doratestfinding.form.php : constat sans jeton CSRF" 403 \
  "$(code -d "create_finding=1&parent=test&items_id=$(id doratest_A)&title=x" "$P/doratestfinding.form.php")"
expect "front/doratestfinding.form.php : type de fiche inconnu" 400 \
  "$(code -d "create_finding=1&parent=User&items_id=2&title=x&_glpi_csrf_token=$(csrf)" "$P/doratestfinding.form.php")"
case $ROLE in
  none|reader)
    expect "front/doratest.form.php : ajout sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&planned_date=2026-05-01&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/doratest.form.php")"
    expect "front/doratest.php : reprise du programme sans le droit de creer" 403 \
      "$(code -d "copy_programme=1&programme_year=2090&_glpi_csrf_token=$(csrf)" "$P/doratest.php")"
    expect "front/doratestfinding.form.php : constat sans le droit de modifier" 403 \
      "$(code -d "create_finding=1&parent=test&items_id=$(id doratest_A)&title=x&_glpi_csrf_token=$(csrf)" "$P/doratestfinding.form.php")"
    expect "front/config.php : reglages des tests DORA sans le droit de modifier" 403 \
      "$(code -d "save_dora_testing=1&tlpt_designated=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  limited|general)
    expect "front/doratest.form.php : suppression du test de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id doratest_B)&_glpi_csrf_token=$(csrf)" "$P/doratest.form.php")"
    expect "front/doratestfinding.form.php : constat sur le test de B (autre entite)" 403 \
      "$(code -d "create_finding=1&parent=test&items_id=$(id doratest_B)&title=x&_glpi_csrf_token=$(csrf)" "$P/doratestfinding.form.php")" ;;
esac

tlpt=403; see_tlpt=non
[ "$ROLE" = limited ] && { tlpt=200; see_tlpt=oui; }
expect "front/doratlpt.php : droit dedie" $tlpt "$(code "$P/doratlpt.php")"
expect "front/doratlpt.form.php : TLPT de A" $tlpt "$(code "$P/doratlpt.form.php?id=$(id doratlpt_A)")"
expect "front/doratlpt.form.php : TLPT de B" 403 "$(code "$P/doratlpt.form.php?id=$(id doratlpt_B)")"
tlpt_list=$(curl -s -c "$JAR" -b "$JAR" "$P/doratlpt.php")
contains "TLPT : fiche de A" "TLPT fictif securite A" $see_tlpt "$tlpt_list"
contains "TLPT : fiche de B jamais montree" "TLPT fictif securite B" non "$tlpt_list"
contains "TLPT : lien du menu" "front/doratlpt.php" $see_tlpt "$dora_list"
contains "TLPT : preuve des referentiels" "front/doratlpt.php" $see_tlpt \
  "$(curl -s -c "$JAR" -b "$JAR" "$P/referentiels.php")"
expect "front/doratlpt.form.php : modification de B" 403 \
  "$(code -d "update=1&id=$(id doratlpt_B)&name=x&_glpi_csrf_token=$(csrf)" "$P/doratlpt.form.php")"
expect "front/doratestfinding.form.php : constat sur le TLPT de B" 403 \
  "$(code -d "create_finding=1&parent=tlpt&items_id=$(id doratlpt_B)&title=x&_glpi_csrf_token=$(csrf)" "$P/doratestfinding.form.php")"
if [ "$ROLE" != limited ]; then
  expect "front/doratlpt.form.php : ajout sans le droit dedie" 403 \
    "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/doratlpt.form.php")"
fi
