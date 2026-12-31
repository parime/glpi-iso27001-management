# Issue #2013 : generation planifiee du dossier de preuves et direction (onglet controls de la
# configuration), front/certificationsampling.pdf.php, mesures bloquees en PDF, processus d'un constat.
# Fragment charge par tests/security/access-matrix.sh.
pack_schedule() { code -d "save_evidence_pack_schedule=1&$1" "$P/config.php"; }
management() { code -d "save_audit_management=1&$1" "$P/config.php"; }
case $ROLE in
  none)
    expect "front/certificationsampling.pdf.php : sans droit" 403 "$(code "$P/certificationsampling.pdf.php")"
    expect "front/controlblocker.export.php en PDF : sans droit" 403 \
      "$(code "$P/controlblocker.export.php?format=pdf")" ;;
  *)
    contains "plan d'echantillonnage : PDF" "%PDF-" oui "$(body "$P/certificationsampling.pdf.php" | head -c 8)"
    contains "mesures bloquees : PDF" "%PDF-" oui "$(body "$P/controlblocker.export.php?format=pdf" | head -c 8)"
    finding_form=$(tab 'GlpiPlugin%5CGrcmanager%5CNonconformity' 'GlpiPlugin%5CGrcmanager%5CNonconformity$main' \
      "$(id nc_process_A)")
    contains "constat : processus de A propose" "Processus constat securite A" oui "$finding_form"
    contains "constat : processus de B" "Processus constat securite B" $SEE_B "$finding_form" ;;
esac
case $ROLE in
  none|reader)
    expect "front/config.php : planification du dossier sans droit" 403 \
      "$(pack_schedule "pack_schedule_entity=0&_glpi_csrf_token=$(csrf)")"
    # Issue #2021 : retirer un perimetre demande le meme droit.
    expect "front/config.php : perimetre planifie retire sans droit" 403 \
      "$(code -d "delete_evidence_pack_schedule=1&pack_schedule_id=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : direction sans droit" 403 "$(management "_glpi_csrf_token=$(csrf)")" ;;
  admin)
    settings=$(body "$P/config.php?tab=controls")
    contains "configuration : planification du dossier" 'name="save_evidence_pack_schedule"' oui "$settings"
    contains "configuration : direction" 'name="save_audit_management"' oui "$settings"
    expect "front/config.php : planification sans jeton CSRF" 403 "$(pack_schedule "pack_schedule_entity=0")"
    expect "front/config.php : direction sans jeton CSRF" 403 "$(management "audit_management_users[]=2")"
    expect "front/config.php : perimetre planifie inconnu" 403 \
      "$(pack_schedule "pack_schedule_id=999999&pack_schedule_entity=0&_glpi_csrf_token=$(csrf)")"
    # Laissees desactivee et vide (valeurs par defaut).
    expect "front/config.php : planification du dossier" 302 \
      "$(pack_schedule "pack_schedule_entity=0&_glpi_csrf_token=$(csrf)")"
    expect "front/config.php : direction" 302 "$(management "_glpi_csrf_token=$(csrf)")" ;;
esac
