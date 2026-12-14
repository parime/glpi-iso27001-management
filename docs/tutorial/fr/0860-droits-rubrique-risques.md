### Donner à un profil l'accès aux seuls risques (clauses 6.1.2 et 8.2)

Un propriétaire de risques ou un comité des risques n'a pas à voir les audits, les formations ni
les vulnérabilités du parc. La rubrique **Risques** a son propre droit, qui ouvre aussi la rubrique
**Analyses de risques**.

1. Ouvrez **Administration > Profils**, choisissez le profil, puis l'onglet **GRC Manager**.
2. Cochez la ligne **Risques (registre, risques signalés, appétence, indicateurs de risque, analyses
   de risques, EBIOS RM, événements de perte)** : **Lecture** pour consulter ; **Création** et
   **Modification** pour coter et traiter les risques ; **Mettre à la corbeille** et **Supprimer
   définitivement** pour le gestionnaire des risques.
3. Laissez décochées **Gouvernance de la sécurité (SMSI)** et **Registres sensibles** si le profil
   ne doit voir que les risques : les registres sensibles ouvrent les risques fournisseurs, les
   vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
4. Enregistrez. Les personnes de ce profil voient dans le menu les rubriques **Risques** et
   **Analyses de risques**, **Mon espace**, et les cartes des risques du tableau de bord ; toute autre
   page du plugin leur est refusée. Elles doivent se reconnecter pour que le changement s'applique.

Rien ne change à la mise à jour : chaque profil reçoit, pour la ligne **Risques**, les cases qu'il
avait pour **Registres sensibles**, que le registre des risques exigeait jusque-là. Les profils prêts
à l'emploi de la gestion des risques (Configuration > Plugins > GRC Manager, onglet Risques) reçoivent
cette ligne à la place des registres sensibles.
