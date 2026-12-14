### Donner à un profil l'accès aux seuls risques, fournisseurs ou audits (clauses 6.1.2, 8.2, 9.2 et mesure A.5.19)

Un propriétaire de risques ou un comité des risques n'a pas à voir les audits, les formations ni
les vulnérabilités du parc. La rubrique **Risques** a son propre droit, qui ouvre aussi la rubrique
**Analyses de risques**.

1. Ouvrez **Administration > Profils**, choisissez le profil, puis l'onglet **GRC Manager**.
2. Cochez la ligne **Risques (registre, risques signalés, appétence, indicateurs de risque, analyses
   de risques, EBIOS RM, événements de perte)** : **Lecture** pour consulter ; **Création** et
   **Modification** pour coter et traiter les risques ; **Mettre à la corbeille** et **Supprimer
   définitivement** pour le gestionnaire des risques.
3. Laissez décochées **Gouvernance de la sécurité (SMSI)**, **Sécurité des fournisseurs** et
   **Registres sensibles** si le profil ne doit voir que les risques : les registres sensibles
   ouvrent les vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
4. Enregistrez. Les personnes de ce profil voient dans le menu les rubriques **Risques** et
   **Analyses de risques**, **Mon espace**, et les cartes des risques du tableau de bord ; toute autre
   page du plugin leur est refusée. Elles doivent se reconnecter pour que le changement s'applique.

Rien ne change à la mise à jour : chaque profil reçoit, pour la ligne **Risques**, les cases qu'il
avait pour **Registres sensibles**, que le registre des risques exigeait jusque-là. Les profils prêts
à l'emploi de la gestion des risques (Configuration > Plugins > GRC Manager, onglet Risques) reçoivent
cette ligne à la place des registres sensibles.

Même principe pour la personne qui suit les tiers : la ligne **Sécurité des fournisseurs** ouvre
les risques fournisseurs, les évaluations, les questionnaires, la posture et les signalements des
fournisseurs, ainsi que l'onglet sécurité de la fiche fournisseur. Donnez-lui aussi, dans l'onglet
**Gestion** du profil, la lecture des **Fournisseurs**. À la mise à jour, cette ligne reprend
également les cases des **Registres sensibles**.

Pour un auditeur interne, la ligne **Audits** ouvre les audits, le programme d'audit, les demandes
de preuves des auditeurs et l'échantillonnage de certification ; les constats de certification et
les preuves des mesures demandent aussi **Gouvernance de la sécurité (SMSI)**. Sans la ligne **Personnel et
sensibilisation**, le programme d'audit montre la qualification de chaque auditeur, sans le détail
de ses formations. À la mise à jour, cette ligne reprend les cases de **Gouvernance de la sécurité
(SMSI)**.
