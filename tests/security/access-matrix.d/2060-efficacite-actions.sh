# shellcheck shell=bash
# Issue #2060 : actions d'une non-conformite et verification de leur efficacite. Lire demande de lire la
# fiche, ecrire de pouvoir la modifier ; rien sur un constat d'une autre entite, meme confie a la personne.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
P=${P:-$BASE/plugins/grcmanager/front}
NAF="$P/nonconformityaction.form.php"
na_tab() { tab GlpiPlugin%5CGrcmanager%5CNonconformity 'GlpiPlugin%5CGrcmanager%5CNonconformityActionTab$1' "$1"; }
na_post() { code -d "$1&_glpi_csrf_token=$(csrf)" "$NAF"; }
NA_FK=plugin_grcmanager_nonconformities_id
NA_A=$(na_tab "$(id nc_A)")
contains "onglet Actions : action de A" "Action constat securite A" \
  "$(case $ROLE in none) echo non ;; *) echo oui ;; esac)" "$NA_A"
contains "onglet Actions : action de B" "Action constat securite B" "$SEE_B" "$(na_tab "$(id nc_B)")"
contains "onglet Actions : verification de B" "Critere securite B" "$SEE_B" "$(na_tab "$(id nc_B)")"
contains "Mon espace GRC : action sur un constat de B" "Action constat securite B" non \
  "$(curl -s -c "$JAR" -b "$JAR" "$P/myspace.php")"
if [ "$ROLE" != admin ]; then
  expect "action de B : page de modification" 403 "$(code "$NAF?id=$(id nc_action_B)")"
  expect "action de B : modifier" 403 "$(na_post "save_action=1&id=$(id nc_action_B)&description=Force")"
  # La fiche envoyee ne remplace jamais celle de l'action.
  expect "action de B : modifier en citant le constat de A" 403 \
    "$(na_post "save_action=1&id=$(id nc_action_B)&$NA_FK=$(id nc_A)&description=Force")"
  expect "action de B : supprimer" 403 "$(na_post "delete_action=1&id=$(id nc_action_B)")"
  expect "constat de B : ajouter une action" 403 "$(na_post "save_action=1&$NA_FK=$(id nc_B)&description=Force")"
  expect "constat de B : prevoir la verification" 403 \
    "$(na_post "save_plan=1&$NA_FK=$(id nc_B)&planned_date=2031-01-01&criterion=Force")"
  expect "constat de B : enregistrer un resultat" 403 \
    "$(na_post "save_result=1&$NA_FK=$(id nc_B)&result=effective&users_id_reviewer=2&comment=Force")"
fi
case $ROLE in
  none|reader|general)
    contains "onglet Actions en lecture seule" 'name="save_' non "$NA_A"
    expect "constat de A : ajouter une action sans droit" 403 \
      "$(na_post "save_action=1&$NA_FK=$(id nc_A)&description=Force")"
    expect "constat de A : enregistrer un resultat sans droit" 403 \
      "$(na_post "save_result=1&$NA_FK=$(id nc_A)&result=effective&users_id_reviewer=2&comment=Force")" ;;
  *)
    # Sans verification concluante, le statut « Verifiee » est refuse meme avec un formulaire forge.
    expect "constat de A : statut Verifiee force" 302 \
      "$(code -d "update=1&id=$(id nc_A)&status=verified&corrective_action=Action securite&_glpi_csrf_token=$(csrf)" \
        "$P/nonconformity.form.php")"
    contains "constat de A : toujours pas verifie" "grc-nc-review-old" non "$(na_tab "$(id nc_A)")"
    na_post "save_result=1&$NA_FK=$(id nc_A)&result=effective&users_id_reviewer=2&comment=" > /dev/null
    contains "resultat sans commentaire : rien d'enregistre" "grc-nc-review-history" non "$(na_tab "$(id nc_A)")" ;;
esac
expect "action inconnue" "$(case $ROLE in none) echo 403 ;; *) echo 404 ;; esac)" "$(code "$NAF?id=99999999")"
expect "action sans jeton CSRF" 403 "$(code -d "save_action=1&$NA_FK=$(id nc_A)&description=Force" "$NAF")"
