### Added

- **Référentiel TISAX / VDA ISA (automobile)** (issue #1870). Nouveau référentiel sectoriel,
  facultatif et désactivé par défaut, pour préparer l'auto-évaluation demandée par les constructeurs
  et leurs sous-traitants. La configuration choisit, pour chaque entité GLPI, le niveau d'évaluation
  (AL 1 à AL 3) et les modules : sécurité de l'information, protection des prototypes, protection des
  données personnelles. Le registre **Réglementations > TISAX** suit les 77 questions de la version
  2027.1 : niveau de maturité de 0 à 5 saisi dans le tableau (niveau visé : 3), conforme ou non pour
  les données personnelles, non applicable avec justification obligatoire, responsable, échéance et
  preuves. Résultat par module calculé comme dans le questionnaire, exports CSV et PDF, carte du
  tableau de bord, score dans l'évaluation par référentiel, questions reliées affichées sur les
  mesures de l'Annexe A. Les correspondances avec ISO 27001, ISO 27701 et le RGPD sont indicatives ;
  seuls les numéros officiels sont repris, les libellés courts sont écrits par le projet.
