# shellcheck shell=bash
# Issue #2007 : export CSV et filtre des mesures bloquees, alerte des licences logicielles arrivant a
# echeance (onglet Parc de la configuration). Fragment charge par tests/security/access-matrix.sh.
# Le constat de B cite la meme mesure que celui de A : il ne doit jamais sortir pour un profil limite a A.
case $ROLE in
  none)
    expect "front/controlblocker.export.php : sans droit" 403 "$(code "$P/controlblocker.export.php")" ;;
  *)
    export_csv=$(body "$P/controlblocker.export.php")
    contains "mesures bloquees (CSV) : constat de A" "Constat securite A" oui "$export_csv"
    contains "mesures bloquees (CSV) : constat de B" "Constat securite B" $SEE_B "$export_csv"
    contains "mesures bloquees (CSV) : pas de page HTML" "<html" non "$export_csv"
    contains "mesures bloquees, filtre non-conformites : constat de A" "Constat securite A" oui \
      "$(body "$P/controlblocker.php?category=nonconformity")"
    contains "mesures bloquees, filtre non-conformites : constat de B" "Constat securite B" $SEE_B \
      "$(body "$P/controlblocker.php?category=nonconformity")"
    contains "mesures bloquees (CSV), filtre tests : aucun constat" "Constat securite A" non \
      "$(body "$P/controlblocker.export.php?category=test")" ;;
esac
license_alert() { code -d "save_license_expiry_alert=1&$1" "$P/config.php"; }
case $ROLE in
  none|reader)
    expect "front/config.php : alerte des licences sans droit de modification" 403 \
      "$(license_alert "license_expiry_alert_enabled=1&_glpi_csrf_token=$(csrf)")" ;;
  limited)
    # Droit de configuration du plugin, sans la lecture native des licences : refuse et bloc cache.
    contains "configuration, onglet Parc : alerte des licences cachee" 'name="save_license_expiry_alert"' non \
      "$(body "$P/config.php?tab=assets")"
    expect "front/config.php : alerte des licences sans lecture des licences" 403 \
      "$(license_alert "license_expiry_alert_enabled=1&_glpi_csrf_token=$(csrf)")" ;;
  admin)
    contains "configuration, onglet Parc : alerte des licences" 'name="save_license_expiry_alert"' oui \
      "$(body "$P/config.php?tab=assets")"
    expect "front/config.php : alerte des licences sans jeton CSRF" 403 \
      "$(license_alert "license_expiry_alert_enabled=1")"
    # Laissee desactivee (valeur par defaut).
    expect "front/config.php : alerte des licences" 302 "$(license_alert "_glpi_csrf_token=$(csrf)")" ;;
esac
