# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #2013 : planification du dossier de preuves, direction et processus d'un constat.
check "front/config.php, onglet Mesures (dossier planifie, direction)" "$P/config.php?tab=controls"
check "front/evidencepack.php (etat de la planification)" "$P/evidencepack.php"
check "front/certificationsampling.php, cycle hors liste" "$P/certificationsampling.php?start=%22%3E%3Cimg%20src%3Dx%3E"
