# shellcheck shell=bash
# Issue #840 : virtualisation (Proxmox VE, vCenter), VM lue de l'entite A seulement ; lecture et
# effacement refuses en lecture seule.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/virtualization.php
if [ "$ROLE" = reader ]; then
  contains "virtualisation : VM de A" "VM virt securite A" oui "$(body "$P/virtualization.php")"
  contains "virtualisation : rien de B" "VM virt securite B" non "$(body "$P/virtualization.php")"
  expect "front/virtualization.php : lecture en lecture seule" 403 \
    "$(code -d "read_virtualization=1&_glpi_csrf_token=$(csrf)" "$P/virtualization.php")"
  expect "front/virtualization.php : effacement en lecture seule" 403 \
    "$(code -d "clear_virtualization=1&_glpi_csrf_token=$(csrf)" "$P/virtualization.php")"
fi
