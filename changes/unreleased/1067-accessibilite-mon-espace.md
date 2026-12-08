### Fixed

- **Accessibilité de la rubrique « Mon espace »** (issue #1067, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : « Mon espace GRC », « Mes demandes de preuves » et « Signaler un risque ».
  - Les titres des cartes passent en `h2`, juste sous le titre `h1` de la page, et le sous-titre
    « Documents de cette demande » en `h3` : la hiérarchie des titres est continue, sans changement
    d'apparence.
  - Thème clair : sur une ligne en retard (fond rouge pâle), la date d'échéance est écrite en rouge
    foncé, lisible (au moins 4,5:1), au lieu du rouge vif de Tabler qui passait sous ce seuil.
  - Interface simplifiée : ces pages ont elles aussi leur titre `h1` (lu par les lecteurs d'écran).
  - Bouton « Retirer » d'une pièce (icône seule) : nom lu par les lecteurs d'écran, avec le nom
    du document.
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre les trois pages et
    vérifie le contraste de tout le contenu de leurs cartes.
