### Added

- **Veille réglementaire** (issue #1869, mesure A.5.31 et exigence 4.2). Nouvelle page Réglementations >
  Veille réglementaire : chaque évolution d'un texte (nouveau texte, modification, acte d'exécution,
  transposition, recommandation d'une autorité, exigence d'un client) a son émetteur, son lien officiel, ses
  dates, un résumé rédigé par la personne et un responsable. Celui-ci la déclare **applicable** (analyse
  d'impact obligatoire) ou **non applicable** (motif obligatoire) dans le délai réglé, avec les obligations du
  registre et les référentiels concernés. Une évolution applicable donne des actions (mettre à jour une
  obligation, une politique, une mesure, la déclaration d'applicabilité...) avec un responsable et une
  échéance, visibles dans « Mon espace » ; elle se clôt une fois les actions faites ou justifiées. Aucun statut
  de conformité ni aucune évaluation ne change tout seul. Onglet « Veille réglementaire » sur la fiche d'une
  obligation, lien facultatif vers une modification du SMSI (exigence 6.3) quand ce registre est installé.
- **Sources publiques de la veille**, désactivées par défaut (Configuration > Plugins > GRC Manager, onglet
  Référentiels) : EUR-Lex, CNIL, Comité européen de la protection des données et Commission européenne
  (stratégie numérique), lues une fois par jour par la tâche automatique « Regulatoryfeed », avec le proxy de
  GLPI. Les publications attendent d'être suivies ou écartées par une personne ; rien n'entre seul dans le
  registre.
- Preuve automatique sur la mesure A.5.31 et l'exigence 4.2, section « Veille réglementaire » du dossier de la
  revue de direction, carte « Évolutions réglementaires à qualifier » du tableau de bord.

### Changed

- Rubrique Réglementations : l'évaluation par référentiel et les correspondances entre référentiels partagent
  un même onglet, pour garder une barre de sept onglets au plus. Le menu est gardé en session : la nouvelle
  page y apparaît à la connexion suivante.
