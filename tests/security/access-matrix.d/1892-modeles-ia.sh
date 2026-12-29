# shellcheck shell=bash
# Issue #1892 : modeles, versions, validations et jeux de donnees d'IA. Droits du registre des systemes d'IA,
# dans les entites de la session ; un modele de B lie a un systeme de A n'est pas nomme a qui ne voit pas B.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/aimodel.php front/aidataset.php
AIP='GlpiPlugin%5CGrcmanager%5C'
case $ROLE in
  none)   AIR_SEE=non; AIR_FORM=403; AIR_SAVE=403 ;;
  reader) AIR_SEE=oui; AIR_FORM=200; AIR_SAVE=403 ;;
  *)      AIR_SEE=oui; AIR_FORM=200; AIR_SAVE=302 ;;
esac
AIR_FORM_B=403; [ "$ROLE" = admin ] && AIR_FORM_B=200
if [ "$ROLE" != none ]; then
  expect "front/aimodel.php : $ROLE" 200 "$(code "$P/aimodel.php")"
  expect "front/aidataset.php : $ROLE" 200 "$(code "$P/aidataset.php")"
fi
for page in aimodel aidataset; do
  expect "front/$page.form.php : element de A" $AIR_FORM "$(code "$P/$page.form.php?id=$(id ${page}_A)")"
  expect "front/$page.form.php : element de B" $AIR_FORM_B "$(code "$P/$page.form.php?id=$(id ${page}_B)")"
  air_add="add=1&name=Ajout+securite+1892&entities_id=$(id a)"
  # Pages : front/aimodel.form.php et front/aidataset.form.php.
  expect "front/$page.form.php : ajout sans jeton CSRF" 403 "$(code -d "$air_add" "$P/$page.form.php")"
  # Le profil general a le droit d'ajouter, mais son passage est compare ligne a ligne (security-e2e.sh) : il
  # ne cree rien ici, l'ajout permis est verifie avec les profils limited et admin.
  if [ "$ROLE" != general ]; then
    expect "front/$page.form.php : ajout dans A" $AIR_SAVE \
      "$(code -d "$air_add&_glpi_csrf_token=$(csrf)" "$P/$page.form.php")"
  fi
  if [ "$ROLE" != admin ]; then
    expect "front/$page.form.php : suppression dans B" 403 \
      "$(code -d "purge=1&id=$(id ${page}_B)&_glpi_csrf_token=$(csrf)" "$P/$page.form.php")"
  fi
done
contains "versions : modele de A" "Criteres securite A" $AIR_SEE \
  "$(tab "${AIP}AiModel" "${AIP}AiModelVersion\$1" "$(id aimodel_A)")"
contains "versions : modele de B" "Criteres securite B" "$SEE_B" \
  "$(tab "${AIP}AiModel" "${AIP}AiModelVersion\$1" "$(id aimodel_B)")"
air_system=$(tab "${AIP}AiSystem" "${AIP}AiSystem\$main" "$(id aisystem_1892)")
contains "systeme de A : son modele de A" "Modele IA fictif securite A" $AIR_SEE "$air_system"
contains "systeme de A : le modele de B n'est pas nomme" "Modele IA fictif securite B" "$SEE_B" "$air_system"
air_version="update_version=1&models_id=$(id aimodel_A)&versions_id=$(id aimodelversion_A)"
expect "front/aimodelversion.form.php : ouverture directe" 400 "$(code "$P/aimodelversion.form.php")"
expect "front/aimodelversion.form.php : modifier sans jeton CSRF" 403 \
  "$(code -d "$air_version" "$P/aimodelversion.form.php")"
expect "front/aimodelversion.form.php : modifier une version de A" $AIR_SAVE \
  "$(code -d "$air_version&_glpi_csrf_token=$(csrf)" "$P/aimodelversion.form.php")"
air_link="add_dataset=1&systems_id=$(id aisystem_1892)&datasets_id=$(id aidataset_A)&purpose=test"
expect "front/aisystemresource.form.php : ouverture directe" 400 "$(code "$P/aisystemresource.form.php")"
expect "front/aisystemresource.form.php : lier sans jeton CSRF" 403 \
  "$(code -d "$air_link" "$P/aisystemresource.form.php")"
expect "front/aisystemresource.form.php : lier a un systeme de A" $AIR_SAVE \
  "$(code -d "$air_link&_glpi_csrf_token=$(csrf)" "$P/aisystemresource.form.php")"
if [ "$ROLE" != admin ]; then
  expect "front/aimodelversion.form.php : modele de B" 403 \
    "$(code -d "add_version=1&name=x&models_id=$(id aimodel_B)&_glpi_csrf_token=$(csrf)" "$P/aimodelversion.form.php")"
  expect "front/aisystemresource.form.php : systeme de B" 403 \
    "$(code -d "add_dataset=1&systems_id=$(id aisystem_B)&_glpi_csrf_token=$(csrf)" "$P/aisystemresource.form.php")"
fi
