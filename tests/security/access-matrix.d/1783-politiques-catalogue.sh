# shellcheck shell=bash
# Issue #1783 (lots 2 a 4) : catalogue par type, recherche plein texte, classification de
# confidentialite et journal de consultation de « Mes politiques »
# (setup.d/1783-politiques-catalogue.php). Le public est applique avant la recherche : un mot
# present seulement dans la politique fournisseurs (destinee a iso-lecteur) ne remonte rien pour
# les autres, ni resultat, ni extrait, ni compteur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
secret_search=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?search=motsecret1783")
library=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php")
public_id=$(id library_public_policy)
restricted_id=$(id library_restricted_policy)
logged_id=$(id library_logged_policy)
# Publique : visible de toute personne connectee, meme sans diffusion ; page de lecture ouverte.
contains "Mes politiques : politique publique sans diffusion" "Politique publique 1783" oui "$library"
contains "Mes politiques : texte de la politique publique" "Texte PUB-1783" oui "$library"
expect "Mes politiques : page de lecture d'une politique publique" 200 "$(code "$P/policylibrary.php?id=$public_id")"
# Interne : jamais sans diffusion ; restreinte : gestionnaires seulement.
contains "Mes politiques : politique interne non diffusee absente" "Politique fournisseurs 1783" \
  "$([ "$ROLE" = reader ] && echo oui || echo non)" "$library"
expect "Mes politiques : page de lecture inexistante" 403 "$(code "$P/policylibrary.php?id=999999999")"
expect "Mes politiques : page de lecture, identifiant en tableau" 403 "$(code "$P/policylibrary.php?id%5B%5D=1")"
# Journal de consultation : ni texte dans la liste, texte sur la page de lecture.
contains "Mes politiques : texte d'une politique journalisee hors de la liste" "Texte LOG-1783" non "$library"
contains "Mes politiques : lien de lecture d'une politique journalisee" "policylibrary.php?id=$logged_id" oui "$library"
# La page de lecture d'une politique journalisee ecrit une ligne : ouverte seulement par les profils
# qui passent hors du comptage des lignes (limited avant, admin apres ; none et reader n'ecrivent rien).
# Filtre par type : la politique publique (sante et securite) seule.
health=$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?type=health_safety")
contains "Mes politiques : filtre par type" "Politique publique 1783" oui "$health"
# Les suggestions gardent tous les noms destines a la personne : l'absence se lit sur les cartes.
contains "Mes politiques : filtre par type, autre type absent" "data-policy=\"$logged_id\"" non "$health"
expect "Mes politiques : filtre par type en tableau ignore" 200 "$(code "$P/policylibrary.php?type%5B%5D=x")"
case $ROLE in
  limited|admin)
    contains "Mes politiques : texte sur la page de lecture journalisee" "Texte LOG-1783" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?id=$logged_id")"
    ;;
esac
case $ROLE in
  none)
    contains "plein texte sans droit : politique non destinee" "Politique fournisseurs 1783" non "$secret_search"
    contains "plein texte sans droit : aucun extrait" "<mark>" non "$secret_search"
    contains "plein texte sans droit : aucun resultat" 'id="grc-policylibrary-noresult"' oui "$secret_search"
    contains "plein texte sans droit : code non destine absent" "FRN-1783" non "$secret_search"
    contains "plein texte sans droit : sa politique par un mot du texte" "Politique brouillon securite" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$P/policylibrary.php?search=texte1555")"
    contains "classification sans droit : restreinte absente" "Politique restreinte 1783" non "$library"
    expect "classification sans droit : lecture d'une restreinte refusee" 403 \
      "$(code "$P/policylibrary.php?id=$restricted_id")"
    expect "classification sans droit : lecture d'une interne non destinee refusee" 403 \
      "$(code "$P/policylibrary.php?id=$(id library_supplier_policy)")"
    contains "journal sans droit : onglet de la politique ferme" 'id="grc-policy-consultations"' non \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicyConsultation$1' "$logged_id")"
    ;;
  reader)
    contains "plein texte du destinataire : politique trouvee" "Politique fournisseurs 1783" oui "$secret_search"
    contains "plein texte du destinataire : terme en evidence" "<mark>Motsecret1783</mark>" oui "$secret_search"
    ;;
  admin)
    contains "classification : restreinte visible du gestionnaire" "Politique restreinte 1783" oui "$library"
    expect "classification : lecture d'une restreinte par le gestionnaire" 200 \
      "$(code "$P/policylibrary.php?id=$restricted_id")"
    contains "plein texte du super-admin : politique non destinee absente" "Politique fournisseurs 1783" non \
      "$secret_search"
    consult=$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicyConsultation$1' "$logged_id")
    contains "journal : onglet lisible par le gestionnaire" 'id="grc-policy-consultations"' oui "$consult"
    # Ouvertures du profil limited (passe avant) et de l'admin lui-meme.
    contains "journal : ouvertures notees" 'id="grc-policy-consultations-empty"' non "$consult"
    contains "journal : rien pour une politique sans case cochee" 'id="grc-policy-consultations-empty"' oui \
      "$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicyConsultation$1' "$public_id")"
    ;;
esac
