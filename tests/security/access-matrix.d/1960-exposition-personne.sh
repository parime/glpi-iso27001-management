# shellcheck shell=bash
# Issue #1960 : la date du message a la personne concernee est une preuve de traitement. Elle ne se saisit
# pas : un formulaire modifie (front/breachexposure.form.php) ne la change pas, meme pour qui gere le
# registre ; sans droit de modification, le formulaire est refuse.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
breach_notice_save() {
  code -d "update=1&id=$(id breachexposure)&date_user_notified=2001-02-03+04:05:06&_glpi_csrf_token=$(csrf)" \
    "$P/breachexposure.form.php"
}
case $ROLE in
  none|reader|general)
    expect "exposition : forger la date d'envoi sans droit de modifier" 403 "$(breach_notice_save)" ;;
  limited|admin)
    expect "exposition : enregistrer la fiche" 302 "$(breach_notice_save)"
    contains "exposition : date d'envoi forgee ignoree" "2001-02-03" non \
      "$(body "$P/breachexposure.form.php?id=$(id breachexposure)")" ;;
esac
