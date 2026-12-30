# shellcheck shell=bash
# Issue #1882 : registre RGS, sous-page de Reglementations. Une exigence appartient au dossier
# d'homologation de son systeme (0547) et porte son entite : lecture et modification par entite, fiche,
# tableau et profil. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/rgsrequirement.php "front/rgsrequirement.form.php?id=$(id rgs_A)" \
  "front/rgsrequirement.export.php?format=csv&system=$(id accreditation_A)" \
  "front/rgsrequirement.export.php?format=pdf&system=$(id accreditation_A)"
rgs_post() { code -d "$1&_glpi_csrf_token=$(csrf)" "$P/rgsrequirement.form.php"; }
see_rgs=oui; [ "$ROLE" = none ] && see_rgs=non
rgs_page=$(body "$P/rgsrequirement.php?system=$(id accreditation_B)")
contains "registre RGS : systeme de A" "Homologation fictive securite A" $see_rgs "$rgs_page"
contains "registre RGS : systeme de B" "Homologation fictive securite B" "$SEE_B" "$rgs_page"
contains "registre RGS : avertissement sur la base legale" "data-rgs-warning" $see_rgs "$rgs_page"
expect "export RGS du systeme de B" "$([ "$ROLE" = admin ] && echo 200 || echo 403)" \
  "$(code "$P/rgsrequirement.export.php?format=csv&system=$(id accreditation_B)")"
expect "etats RGS sans jeton CSRF" 403 \
  "$(code -d "save_statuses=1&statuses[$(id rgs_A)]=verified" "$P/rgsrequirement.form.php")"
case $ROLE in
  none|reader)
    expect "etats RGS sans le droit de modifier" 403 "$(rgs_post "save_statuses=1&statuses[$(id rgs_A)]=verified")"
    expect "profil RGS sans le droit de modifier" 403 \
      "$(rgs_post "set_profile=1&profile=all&system=$(id accreditation_A)")"
    expect "regle RGS de A sans le droit de modifier" 403 "$(rgs_post "update=1&id=$(id rgs_A)&comment=securite")"
    contains "registre RGS : aucun enregistrement" 'name="save_statuses"' non "$rgs_page" ;;
  limited|general)
    expect "regle RGS de B (autre entite)" 403 "$(code "$P/rgsrequirement.form.php?id=$(id rgs_B)")"
    expect "modifier une regle RGS de B" 403 "$(rgs_post "update=1&id=$(id rgs_B)&comment=securite")"
    expect "profil RGS du systeme de B" 403 \
      "$(rgs_post "set_profile=1&profile=all&system=$(id accreditation_B)")" ;;
  admin)
    expect "regle RGS de B : super-admin" 200 "$(code "$P/rgsrequirement.form.php?id=$(id rgs_B)")" ;;
esac
