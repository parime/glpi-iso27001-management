# shellcheck shell=bash
# Issue #2017 : dossier surveille, nom de fichier, motif et test d'intrusion pieges. Fragment charge par
# tests/security/xss-check.sh.
check "front/scannerimport.php (dossiers surveilles)" "$P/scannerimport.php?status=all"
check "front/config.php?tab=assets (dossiers surveilles)" "$P/config.php?tab=assets"
check "front/complianceevent.form.php (rapports rattaches)" "$P/complianceevent.form.php?id=$(xid scanfolder_event_xss)"
