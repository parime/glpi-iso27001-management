### Added

- **Dossier d'homologation de sécurité d'un système d'information** (issue #547, RGS et PSSIE) :
  onglet **Homologation** sur la fiche de l'application (Gestion > Applications) et liste des
  systèmes homologués, en attente de décision, bientôt échus et expirés dans GRC >
  **Réglementations** > **Homologations de sécurité**. Le dossier est rattaché à l'application, au
  besoin au processus métier, et assemble sans rien recopier l'étude EBIOS RM, les risques du
  registre (retenus, issus de l'étude ou liés au processus) avec leurs mesures de l'Annexe A, les
  risques résiduels acceptés et les dérogations. Entité et visibilité dans les sous-entités comme
  les autres registres ; un objet lié n'est montré qu'à qui peut le lire.
- **Soumission et décision** : la soumission fige le dossier PDF dans un document de GLPI (lisible
  avec les seuls droits du dossier) avec son empreinte SHA-256 ; l'autorité d'homologation signe la
  décision (homologation, autorisation provisoire ou refus, date, durée, réserves) dans sa session
  GLPI, ou une décision signée sur papier est enregistrée avec le document joint. Celui qui soumet
  le dossier ne le signe pas comme autorité. Échéance calculée, jamais de statut changé
  automatiquement.
- **Rappel avant l'échéance** : tâche automatique `accreditationreminder` (mode externe) qui ouvre
  un ticket de renouvellement pour le responsable du dossier, lié à l'application, une fois par
  dossier.
- **Réglages** dans Configuration > Plugins > GRC Manager, onglet **Mesures, audits et preuves** :
  délai du rappel, durée de validité et autorité d'homologation proposées.
