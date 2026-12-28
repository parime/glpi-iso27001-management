### Décider si un incident est « majeur » au sens de DORA

Une entité financière doit déclarer ses incidents informatiques **majeurs**. Le règlement délégué (UE)
2024/1772 fixe les critères ; GRC vous aide à les comparer à votre incident, et vous décidez.

1. Activez le référentiel **DORA** dans la page de configuration du plugin.
2. Dans **Assistance > Incidents de sécurité**, ouvrez l'incident puis l'onglet **Classification DORA**.
3. Répondez à ce que vous savez. Exemple fictif : le service de virement est en panne, 1 200 clients sur
   10 000 sont touchés, la presse en parle. Laissez le reste sur **Inconnu** : ce n'est jamais compté
   comme « non ».
4. Cliquez sur **Enregistrer et voir la proposition**. Le tableau montre chaque condition, son article,
   votre réponse, le seuil et l'état. Un incident est proposé comme majeur si un service critique est
   touché et si deux seuils sont atteints, ou si un accès malveillant peut entraîner des pertes de données.
5. Sous **Votre décision**, choisissez, donnez la date de classement et vos raisons. Une décision
   « majeur » coche **Incident TIC majeur (DORA)** sur l'incident : les délais démarrent (notification
   initiale sous 4 heures, 24 heures au plus après la détection).
6. Sous **Contenu du rapport**, téléchargez le CSV ou le PDF de la notification voulue. Les champs
   connus sont préremplis, les autres sont marqués **À compléter**. Recopiez-les dans l'outil de votre
   autorité : GRC n'envoie rien.

De nouveaux faits ? Refaites l'évaluation puis décidez à nouveau : l'historique garde tout. Si l'incident
n'est finalement pas majeur alors que l'autorité a déjà été prévenue, GRC rappelle de lui signaler le
reclassement. Le rapport **Incident majeur reclassé comme non majeur** apparaît alors sous **Contenu du
rapport** : il demande une décision « non majeur » prise après une décision « majeur », ou alors qu'une
notification (initiale, intermédiaire ou finale) porte déjà une date.

Une attaque menace sans avoir eu lieu ? La partie **Cybermenace importante** aide à préparer une
notification volontaire, sans délai.

Pour être alerté plus tôt que le règlement ne le demande, baissez un seuil dans la page de configuration du
plugin, cadre **Classification des incidents TIC (DORA)**.
