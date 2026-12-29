# shellcheck shell=bash
# Issue #1866 : plan de communication (exigence 7.4). Lecture avec le droit de la rubrique
# « Organisation du SMSI », dans les entites de la session ; ecriture avec le droit de modifier ET
# l'entite de la communication. La page d'une communication a realiser demande une session et d'etre
# l'emetteur, ou le droit de la rubrique dans l'entite. Jeton CSRF verifie par GLPI.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/ismscommunication.php
com_tab() { tab 'GlpiPlugin%5CGrcmanager%5CIsmsCommunication' 'GlpiPlugin%5CGrcmanager%5CIsmsCommunicationOccurrence$1' "$1"; }
com_post() { code -d "$2&_glpi_csrf_token=$(csrf)" "$P/$1"; }
case $ROLE in
  reader|limited|admin)
    com_list=$(body "$P/ismscommunication.php")
    contains "plan de communication : communication de A" "Communication fictive securite A" oui "$com_list"
    contains "plan de communication : communication de B" "Communication fictive securite B" $SEE_B "$com_list"
    contains "onglet des communications a realiser de A" "Occurrence fictive securite A" oui "$(com_tab "$(id ismscommunication_A)")"
    contains "onglet des communications a realiser de B" "Occurrence fictive securite B" $SEE_B "$(com_tab "$(id ismscommunication_B)")"
    expect "front/ismscommunicationoccurrence.form.php : occurrence de A" 200 \
      "$(code "$P/ismscommunicationoccurrence.form.php?id=$(id ismscommunicationoccurrence_A)")" ;;
esac
case $ROLE in
  none)
    expect "front/ismscommunication.form.php : fiche de A sans droit" 403 "$(code "$P/ismscommunication.form.php?id=$(id ismscommunication_A)")"
    contains "onglet des communications a realiser de A sans droit" "Occurrence fictive securite A" non "$(com_tab "$(id ismscommunication_A)")"
    expect "front/ismscommunicationoccurrence.form.php : ni emetteur ni droit" 403 \
      "$(code "$P/ismscommunicationoccurrence.form.php?id=$(id ismscommunicationoccurrence_A)")"
    expect "front/ismscommunicationoccurrence.form.php : cloture sans droit" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "cancel=1&comment=x&id=$(id ismscommunicationoccurrence_A)")" ;;
  reader|limited)
    expect "front/ismscommunication.form.php : fiche de A" 200 "$(code "$P/ismscommunication.form.php?id=$(id ismscommunication_A)")"
    expect "front/ismscommunication.form.php : fiche de B (autre entite)" 403 "$(code "$P/ismscommunication.form.php?id=$(id ismscommunication_B)")"
    expect "front/ismscommunicationoccurrence.form.php : occurrence de B (autre entite)" 403 \
      "$(code "$P/ismscommunicationoccurrence.form.php?id=$(id ismscommunicationoccurrence_B)")" ;;
  admin)
    expect "front/ismscommunication.form.php : fiche de B : super-admin" 200 "$(code "$P/ismscommunication.form.php?id=$(id ismscommunication_B)")" ;;
esac
expect "front/ismscommunication.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/ismscommunication.form.php")"
expect "front/ismscommunicationoccurrence.form.php : cloture sans jeton CSRF" 403 \
  "$(code -d "cancel=1&comment=x&id=$(id ismscommunicationoccurrence_A)" "$P/ismscommunicationoccurrence.form.php")"
case $ROLE in
  reader)
    expect "front/ismscommunication.form.php : ajout en lecture seule" 403 "$(com_post ismscommunication.form.php "add=1&name=x&entities_id=$(id a)")"
    expect "front/ismscommunication.form.php : modification en lecture seule" 403 "$(com_post ismscommunication.form.php "update=1&name=x&id=$(id ismscommunication_A)")"
    expect "front/ismscommunication.form.php : suppression en lecture seule" 403 "$(com_post ismscommunication.form.php "purge=1&id=$(id ismscommunication_A)")"
    expect "front/ismscommunicationoccurrence.form.php : cloture en lecture seule" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "complete=1&date_done=2026-01-01&id=$(id ismscommunicationoccurrence_A)")"
    expect "front/ismscommunicationoccurrence.form.php : reouverture en lecture seule" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "reopen=1&id=$(id ismscommunicationoccurrence_A)")"
    expect "front/ismscommunicationoccurrence.form.php : ajout en lecture seule" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "add=1&date_due=2026-01-01&plugin_grcmanager_ismscommunications_id=$(id ismscommunication_A)")" ;;
  limited)
    expect "front/ismscommunication.form.php : modification de B (autre entite)" 403 "$(com_post ismscommunication.form.php "update=1&name=x&id=$(id ismscommunication_B)")"
    expect "front/ismscommunication.form.php : suppression de B (autre entite)" 403 "$(com_post ismscommunication.form.php "purge=1&id=$(id ismscommunication_B)")"
    expect "front/ismscommunicationoccurrence.form.php : cloture de B (autre entite)" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "cancel=1&comment=x&id=$(id ismscommunicationoccurrence_B)")"
    expect "front/ismscommunicationoccurrence.form.php : ajout sur B (autre entite)" 403 \
      "$(com_post ismscommunicationoccurrence.form.php "add=1&date_due=2026-01-01&plugin_grcmanager_ismscommunications_id=$(id ismscommunication_B)")" ;;
esac
