### Added

- **Ressources du SMSI** (issue #1865, ISO 27001, exigence 7.1). Nouvelle page dans **Organisation du
  SMSI** : budget accordé, effectifs internes et prestataires de l'entité pour chaque exercice ;
  consommé, engagé, disponible et en attente de financement ; charge prévue comparée aux jours
  disponibles ; actions de traitement à chiffrer ou à financer ; ventilation par risque, par domaine de
  l'Annexe A et par mesure ; coût du point de score de risque gagné (résiduel saisi, sinon proposé).
- Onglet **Ressources** sur les risques (coût prévu, coût réel, charge, exercice et financement de chaque
  action) et sur les mesures (une ligne par exercice). Les coûts d'un projet GLPI lié sont lus dans le
  projet, jamais recopiés, et comptés une seule fois.
- Droit **Budget du SMSI** (lecture, modification) : sans lui, aucun montant n'est affiché. À la mise à
  jour, il est donné au Super-Admin et à la personne qui met à jour ; à attribuer aux autres profils.
- Preuve automatique sur l'exigence 7.1 et section **Ressources** dans le dossier de revue de direction.
  Les montants n'y sont repris que sur demande ; le PDF ne s'ouvre alors qu'avec le droit du budget.
- Réglages dans la configuration du plugin : devise, premier mois de l'exercice, jours travaillés par an.

### Changed

- **Estimation financière des risques** : le coût des actions et leur retour sur investissement
  demandent maintenant le droit **Budget du SMSI**. Les coûts déjà saisis sont conservés.
