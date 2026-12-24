# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1812 : usage energetique, indicateur, action energie et releve (lot 3) pieges : listes, fiches, fiches
# preremplies depuis l'usage et l'indicateur, page des exigences. La norme ISO 50001 est activee le
# temps des controles (super-admin), puis les normes du jeu (SMSI et RGPD) sont remises.
xss_standards_1812() {
  local token data s
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
    | sed 's/.*content="//;s/"//')
  data="update_active_standards=1&_glpi_csrf_token=$token"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
}
xss_standards_1812 iso27001 iso50001 gdpr
check "front/energyuse.php" "$P/energyuse.php"
check "fiche d'un usage energetique" "$P/energyuse.form.php?id=$(id energy_use_A)"
check "front/energyindicator.php" "$P/energyindicator.php"
check "fiche d'un indicateur energetique" "$P/energyindicator.form.php?id=$(id energy_indicator_A)"
check "nouvel indicateur prerempli depuis l'usage" "$P/energyindicator.form.php?energyuses_id=$(id energy_use_A)"
check "front/energyaction.php" "$P/energyaction.php"
check "fiche d'une action energie" "$P/energyaction.form.php?id=$(id energy_action_A)"
check "nouvelle action preremplie depuis l'indicateur" \
  "$P/energyaction.form.php?energyindicators_id=$(id energy_indicator_A)"
check "front/energyconsumption.php" "$P/energyconsumption.php"
check "fiche d'un releve de consommation" "$P/energyconsumption.form.php?id=$(id energy_consumption_A)"
check "nouveau releve prerempli depuis l'usage" "$P/energyconsumption.form.php?energyuses_id=$(id energy_use_A)"
check "import des releves" "$P/energyconsumption.import.php"
check "exigences d'ISO 50001" "$P/iso50001requirement.php"
xss_standards_1812 iso27001 gdpr
