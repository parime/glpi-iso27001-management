### Added

- **Audits internes : feuilles de travail validées par un relecteur distinct du préparateur** (issue
  #1905, ISO 19011 et ISO 27001, 9.2). Chaque ligne renseignée de la grille d'audit garde son
  préparateur et les personnes qui l'ont complétée. Un autre auditeur de l'équipe, ou le responsable de
  l'audit, la valide ; aucune personne qui a renseigné la feuille ne le peut, ni un audité, ni une session
  ouverte sous l'identité d'un autre. Le contrôle est fait par le serveur, et ces informations ne se
  prennent jamais dans un formulaire. Une feuille validée est figée : la rouvrir demande un motif,
  inscrit au journal d'audit de sécurité et dans l'historique de l'audit. L'onglet **Grille d'audit** et le
  rapport PDF montrent l'avancement, le préparateur et le relecteur ; les feuilles à relire apparaissent
  dans **Mon espace GRC**. En option (Configuration > Plugins > GRC Manager, onglet Mesures, audits et
  preuves), un audit interne ne se termine que si toutes ses lignes sont validées. À la mise à jour, la
  dernière personne à avoir enregistré une ligne déjà auditée en devient le préparateur.
