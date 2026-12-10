# shellcheck shell=bash
# Issue #1451 : revue de direction et rapport au comite des risques en PowerPoint. Memes droits que
# le PDF : le rapport au comite demande le droit des registres sensibles et tout le perimetre ; le
# diaporama de la revue demande de pouvoir modifier la revue (comme la generation du dossier PDF).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
PPTX_COMMITTEE="$P/riskcommitteereport.php?pptx=1"
PPTX_REVIEW="$P/managementreview.dossier.php?pptx=1&id=$(id mreview)&period_start=2026-01-01&period_end=2026-06-30"
pptx_type() { curl -s -o /dev/null -w '%{content_type}' -c "$JAR" -b "$JAR" "$1"; }
pptx_magic() { curl -s -c "$JAR" -b "$JAR" "$1" | head -c 2; }
case $ROLE in
  none)
    expect "front/riskcommitteereport.php?pptx=1 : sans droit" 403 "$(code "$PPTX_COMMITTEE")"
    expect "front/managementreview.dossier.php?pptx=1 : sans droit" 403 "$(code "$PPTX_REVIEW")"
    ;;
  general)
    expect "front/riskcommitteereport.php?pptx=1 : sans le droit des registres sensibles" 403 "$(code "$PPTX_COMMITTEE")"
    ;;
  reader)
    expect "front/riskcommitteereport.php?pptx=1 : rapport au comite en PowerPoint" 200 "$(code "$PPTX_COMMITTEE")"
    expect "front/riskcommitteereport.php?pptx=1 : type PowerPoint" \
      "application/vnd.openxmlformats-officedocument.presentationml.presentation" "$(pptx_type "$PPTX_COMMITTEE")"
    # Lecture seule : comme le dossier PDF, le diaporama de la revue exige de pouvoir la modifier.
    expect "front/managementreview.dossier.php?pptx=1 : revue en lecture seule" 403 "$(code "$PPTX_REVIEW")"
    ;;
  admin)
    expect "front/riskcommitteereport.php?pptx=1 : rapport au comite en PowerPoint" 200 "$(code "$PPTX_COMMITTEE")"
    expect "front/managementreview.dossier.php?pptx=1 : revue de direction en PowerPoint" 200 "$(code "$PPTX_REVIEW")"
    expect "front/managementreview.dossier.php?pptx=1 : archive ZIP (Office Open XML)" PK "$(pptx_magic "$PPTX_REVIEW")"
    expect "front/managementreview.dossier.php?pptx=1 : periode invalide" 400 \
      "$(code "$P/managementreview.dossier.php?pptx=1&id=$(id mreview)&period_start=2026-06-30&period_end=2026-01-01")"
    expect "front/managementreview.dossier.php?pptx=1 : revue inexistante" 404 \
      "$(code "$P/managementreview.dossier.php?pptx=1&id=999999999&period_start=2026-01-01&period_end=2026-06-30")"
    ;;
esac
