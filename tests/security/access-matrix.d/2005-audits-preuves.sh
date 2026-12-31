# shellcheck shell=bash
# Issue #2005 : plan d'actions marque envoye (front/certificationresponse.form.php) et processus
# metier audites (front/auditprogramme.form.php). Fragment charge par tests/security/access-matrix.sh.
mark_sent() { # audit, constat
  code -d "mark_sent=1&plugin_grcmanager_audits_id=$1&findings[]=$2&_glpi_csrf_token=$(csrf)" "$P/certificationresponse.form.php"
}
business() { # audit, processus metier
  code -d "save_processes=1&plugin_grcmanager_audits_id=$1&processes[]=1&has_business_processes=1&business_processes[]=$2&_glpi_csrf_token=$(csrf)" "$P/auditprogramme.form.php"
}
expect "front/certificationresponse.form.php : lecture directe" 400 "$(code "$P/certificationresponse.form.php")"
expect "front/certificationresponse.form.php : sans jeton CSRF" 403 \
  "$(code -d "mark_sent=1&plugin_grcmanager_audits_id=$(id audit_cert)" "$P/certificationresponse.form.php")"
RESPONSE_TAB='GlpiPlugin%5CGrcmanager%5CCertificationResponse$1'
AUDIT_TYPE='GlpiPlugin%5CGrcmanager%5CAudit'
case $ROLE in
  none|reader)
    expect "plan d'actions envoye : sans droit de modifier" 403 "$(mark_sent "$(id audit_cert)" "$(id nc_response_A)")"
    expect "processus metier audites : sans droit de modifier" 403 "$(business "$(id audit)" "$(id process_2005_A)")"
    contains "onglet Reponse a l'organisme : aucun bouton d'envoi" 'name="mark_sent"' non \
      "$(tab "$AUDIT_TYPE" "$RESPONSE_TAB" "$(id audit_cert)")" ;;
  limited)
    expect "plan d'actions envoye : audit de B" 403 "$(mark_sent "$(id audit_cert_B)" "$(id nc_response_B)")"
    expect "plan d'actions envoye : constat de B par l'audit de A" 302 "$(mark_sent "$(id audit_cert)" "$(id nc_response_B)")"
    expect "processus metier audites : audit de B" 403 "$(business "$(id audit_B)" "$(id process_2005_B)")"
    expect "processus metier de B sur l'audit de A" 302 "$(business "$(id audit)" "$(id process_2005_B)")"
    contains "onglet Programme : processus metier de B absent" 'Processus audite securite B' non \
      "$(tab "$AUDIT_TYPE" 'GlpiPlugin%5CGrcmanager%5CAuditProgramme$1' "$(id audit)")" ;;
  admin)
    # L'envoi fait par le profil « limited » au nom du constat de B ne doit rien avoir change.
    contains "constat de B toujours a envoyer" 'name="mark_sent"' oui \
      "$(tab "$AUDIT_TYPE" "$RESPONSE_TAB" "$(id audit_cert_B)")"
    expect "plan d'actions envoye : super-admin" 302 "$(mark_sent "$(id audit_cert)" "$(id nc_response_A)")" ;;
esac
