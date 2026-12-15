### Donner à un profil l'accès aux seuls risques, fournisseurs, audits, non-conformités, politiques, mesures, réglementations, comptes, parc, organisation du SMSI ou pilotage (clauses 5.2, 6.1.2, 6.1.3, 8.2, 9.2, 10 et mesures A.5.18, A.5.19 et A.8.8)

Un propriétaire de risques ou un comité des risques n'a pas à voir les audits, les formations ni
les vulnérabilités du parc. La rubrique **Risques** a son propre droit, qui ouvre aussi la rubrique
**Analyses de risques**.

1. Ouvrez **Administration > Profils**, choisissez le profil, puis l'onglet **GRC Manager**.
2. Cochez la ligne **Risques (registre, risques signalés, appétence, indicateurs de risque, analyses
   de risques, EBIOS RM, événements de perte)** : **Lecture** pour consulter ; **Création** et
   **Modification** pour coter et traiter les risques ; **Mettre à la corbeille** et **Supprimer
   définitivement** pour le gestionnaire des risques.
3. Laissez décochées **Administration du plugin GRC (réglages)**, **Sécurité des fournisseurs** et
   **Registres sensibles** si le profil ne doit voir que les risques : les registres sensibles
   ouvrent les vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
4. Enregistrez. Les personnes de ce profil voient dans le menu les rubriques **Risques** et
   **Analyses de risques**, **Mon espace**, et les cartes des risques du tableau de bord ; toute autre
   page du plugin leur est refusée. Le changement s'applique sans reconnexion, au plus tard cinq
   minutes après l'enregistrement. Pour voir le tableau de bord, le profil a aussi besoin du droit de
   GLPI **Tous les tableaux de bord** (lecture), dans l'onglet **Configuration** du profil.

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
de preuves des auditeurs et l'échantillonnage de certification ; les constats de certification
demandent aussi **Non-conformités et amélioration**, et les preuves des mesures **Mesures de sécurité**. Sans la ligne **Personnel et
sensibilisation**, le programme d'audit montre la qualification de chaque auditeur, sans le détail
de ses formations. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC
(réglages)**.

Pour le responsable qualité, la ligne **Non-conformités et amélioration** ouvre les
non-conformités et leurs actions correctives, le stock d'écarts, les objectifs de sécurité et les
revues de direction. Sans elle, les constats d'un audit et les non-conformités rattachées à une
liste de contrôle, à un contrôle physique ou à un test de mesure ne sont plus montrés ailleurs non
plus. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC (réglages)**.

Pour le rédacteur des politiques, la ligne **Politiques et procédures** ouvre les politiques,
leurs modèles et leurs approbations, les campagnes de prise de connaissance, les procédures
d'exploitation et les applications approuvées. Les approbateurs et les personnes invitées à prendre
connaissance d'une politique n'en ont pas besoin. À la mise à jour, cette ligne reprend les cases
de **Administration du plugin GRC (réglages)**.

Pour la personne qui tient la déclaration d'applicabilité, la ligne **Mesures de sécurité** ouvre
les mesures de l'Annexe A, le cadrage et les versions de la SoA, les tests et les blocages des
mesures, les dérogations, les preuves des mesures et le registre d'informations DORA, avec les
cartes de la SoA du tableau de bord. À la mise à jour, cette ligne reprend les cases de **Administration du plugin GRC
(réglages)**.

Pour le responsable de la conformité, la ligne **Réglementations** ouvre la page des référentiels,
l'évaluation des autres référentiels, les registres nationaux de NIS2 (ReCyF, ACN, DL 125/2025) et
les référentiels personnalisés, le registre des systèmes d'IA et les homologations, sans l'état
de la SoA. À la mise à jour, cette ligne reprend les
cases de **Administration du plugin GRC (réglages)**.

Pour l'administrateur des identités, la ligne **Accès et comptes** ouvre les revues des accès, les
revues périodiques, l'hygiène des comptes, la couverture MFA et le coffre des comptes à privilèges ;
donnez-lui aussi la lecture des **Utilisateurs**. Les accès aux partages de fichiers demandent en
plus les **Registres sensibles**. À la mise à jour, cette ligne reprend les cases de
**Administration du plugin GRC (réglages)**.

Pour la DSI et les administrateurs, la ligne **Sécurité du parc** ouvre la rubrique du même nom :
produits, rapports de scanners, fin de vie, correctifs, durcissement, supervision, sauvegardes,
surface d'attaque, sécurité physique et développement sécurisé, avec la case **Décider des mises
en production**. Donnez-leur aussi la lecture des **Ordinateurs**, des **Applications** ou des
**Changements** selon les écrans. Les vulnérabilités du parc et les flux réseau demandent en plus
les **Registres sensibles**. À la mise à jour, cette ligne reprend les cases de
**Administration du plugin GRC (réglages)**, décision de mise en production comprise.

Pour le responsable du SMSI, la ligne **Organisation du SMSI** ouvre le contexte, les exigences
des clauses 4 à 10, la matrice des responsabilités, le journal des délégations, les contacts
officiels, les obligations et le centre de confiance. Les contacts officiels montrés dans les plans
de continuité et les scénarios de crise suivent aussi cette ligne. À la mise à jour, elle reprend
les cases de **Administration du plugin GRC (réglages)**.

Pour la direction, la ligne **Pilotage** ouvre la maturité, le calendrier de conformité, les
contrôles de cohérence et la préparation à la certification et à NIS2. Le **Tableau de bord**
s'ouvre à tout profil qui a au moins une ligne de rubrique : chacun n'y voit que les cartes de ses
rubriques, et un message explique quand aucune carte ne lui est permise. À la mise à jour, la ligne
**Pilotage** reprend les cases de **Administration du plugin GRC (réglages)**.

Les modèles de messages de crise et leurs listes de diffusion ont leur propre ligne, **Modèles de
messages de crise** : la communication de crise d'un incident les propose à qui peut la mener, mais
seule cette ligne ouvre la bibliothèque pour la consulter ou la modifier. À la mise à jour, elle
reprend les cases de **Administration du plugin GRC (réglages)**.

La ligne **Administration du plugin GRC (réglages)** (anciennement « Gouvernance de la sécurité
(SMSI) ») ne porte plus que :

- les réglages du plugin : page **Configuration** et ses onglets, import et export du fichier de
  réglages, normes actives, échelles de cotation, profils prêts à l'emploi, et les liens
  **Réglages** des écrans (activation des référentiels personnalisés, fin de vie, Dependency-Track
  et SBOM, imports des alertes EDR, délégations et politique des tunnels VPN, avec les droits de
  GLPI ou de la rubrique qu'ils demandent en plus) ;
- les écrans sans ligne propre : classification C/I/A des actifs, questionnaires clients et leurs
  réponses, playbooks de remédiation et leurs étapes ;
- les notes de ces écrans (cases **Lire les notes** et **Modifier les notes** de la ligne).

Le tableau de bord s'ouvre avec cette ligne ou avec n'importe quelle ligne de rubrique. Ne la
donnez qu'aux administrateurs du plugin.
