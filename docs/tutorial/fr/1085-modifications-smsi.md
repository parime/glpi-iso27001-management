### Planifier une modification du SMSI

Un nouveau site, un rachat, un changement d'hébergeur, une réorganisation, un nouveau référentiel ou
le départ du RSSI modifient le système de management lui-même. Ces modifications se planifient
avant d'être faites (exigence 6.3) ; les changements techniques, eux, restent dans les changements
de GLPI.

1. Ouvrez **GRC & Conformité > Non-conformités et amélioration > Modifications du SMSI**, puis
   **Planifier une modification**.
2. Décrivez la modification : ce qui change, le **motif**, la **date prévue**, les **conséquences
   possibles**, la façon dont la sécurité continue d'être pilotée pendant la modification
   (responsable par intérim, période de transition) et les **ressources nécessaires**. Choisissez le
   **responsable** et, au besoin, le changement ou le projet GLPI qui porte le travail technique et
   la revue de direction qui a décidé la modification. Enregistrez : la modification est
   **proposée**.
3. Une autre personne que le demandeur l'approuve ou la refuse avec les boutons **Approuver** et
   **Refuser** de la fiche (un refus doit être motivé). Si des approbateurs sont réglés dans
   **Configuration > Plugins > GRC Manager**, onglet **Général**, cadre **Approbation des
   modifications du SMSI**, eux seuls approuvent et ils sont prévenus par courriel.
4. Onglet **Analyse d'impact** : cochez les domaines touchés (périmètre, contexte, risques,
   déclaration d'applicabilité, politiques, matrice des responsabilités, formation, communication),
   puis **Créer les tâches de mise à jour**. Chaque tâche reçoit un responsable et une échéance ; le
   lien **Ouvrir** mène à l'écran à mettre à jour. Une tâche inutile passe à **Inutile (justifié)**
   avec sa justification.
5. Passez la modification à **En cours**, puis à **Réalisée** : ce n'est possible que lorsque toutes
   ses tâches sont faites ou justifiées. Quelques semaines plus tard, notez la **revue après mise en
   œuvre** : la modification a-t-elle atteint son objectif ?

La fiche de l'exigence 6.3 montre la preuve (modifications des douze derniers mois, part réalisée
avec une analyse d'impact complète, revues après mise en œuvre), le dossier préparatoire de la revue
de direction a une section **Modifications du système de management**, et le tableau de bord
propose la carte **Modifications du SMSI en cours**. Chaque étape est tracée dans l'historique de la
modification ; il faut le droit de la rubrique « Non-conformités et amélioration ».
