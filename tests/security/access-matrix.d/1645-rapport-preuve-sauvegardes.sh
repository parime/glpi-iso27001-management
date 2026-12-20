# shellcheck shell=bash
# Issue #1645 : rapport de preuve des sauvegardes par groupe de processus (PDF interne et externe).
# Sans droit : refusé ; lecteur et super-admin : PDF généré. Fragment chargé par
# tests/security/access-matrix.sh.
readable "front/backupcoverage.php?report=pdf&variant=internal" \
  "front/backupcoverage.php?report=pdf&variant=external"
if [ "$ROLE" = reader ]; then
  # La réponse est un PDF (et non la page HTML de couverture).
  contains "rapport de preuve des sauvegardes : PDF" "%PDF" oui \
    "$(body "$P/backupcoverage.php?report=pdf&variant=external" | head -c 8)"
fi
