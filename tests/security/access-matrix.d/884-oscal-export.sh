# shellcheck shell=bash
# Issue #884 : export OSCAL (catalogue, profil, plan de securite du systeme, resultats des tests).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables). Droit de lire la
# SoA ; seule la SoA de l'entite active (A pour les profils limites a A), jamais celle de B.
readable "front/oscal.export.php?model=catalog" "front/oscal.export.php?model=profile" \
  "front/oscal.export.php?model=system-security-plan" "front/oscal.export.php?model=assessment-results"
case $ROLE in
  none)
    expect "front/oscal.export.php : modele inconnu sans droit" 403 "$(code "$P/oscal.export.php?model=inconnu")"
    ;;
  reader|limited|general)
    expect "front/oscal.export.php : modele inconnu" 400 "$(code "$P/oscal.export.php?model=inconnu")"
    OSCAL_SSP=$(body "$P/oscal.export.php?model=system-security-plan")
    contains "front/oscal.export.php : SoA de A exportee" "Justification securite A" oui "$OSCAL_SSP"
    contains "front/oscal.export.php : SoA de B jamais exportee" "Justification securite B" non "$OSCAL_SSP"
    contains "front/oscal.export.php : version OSCAL" '"oscal-version": "1.2.3"' oui "$OSCAL_SSP"
    ;;
  admin)
    expect "front/oscal.export.php : modele inconnu" 400 "$(code "$P/oscal.export.php?model=inconnu")"
    ;;
esac
