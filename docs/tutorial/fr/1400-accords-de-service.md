### Suivre les accords de service avec ses clients

Vous fournissez des services à plusieurs clients, internes ou externes ? Cette rubrique garde ce que vous
avez promis à chacun, prépare le rapport à lui remettre et conserve le compte rendu des réunions. Elle
apparaît dans **Assistance > Accords de service** quand le référentiel **ISO/IEC 20000-1** est activé
({{step:1005-iso20000-services-it}}). Il faut le droit du plugin sur les réglementations.

1. Cliquez sur **Ajouter**, nommez l'accord et choisissez le client. Prenez son **entité GLPI** s'il en a
   une : elle sépare ses tickets de ceux des autres et permet de calculer les chiffres. Le client ne se
   change plus ensuite. Indiquez la date de début, le responsable et la fréquence des rapports et des
   revues, puis passez le statut à **En vigueur**.
2. Dans l'onglet **Services et niveaux de service**, ajoutez les applications couvertes et les SLA promis,
   avec la part de tickets à traiter dans les délais (par exemple 95 %).
3. Dans l'onglet **Rapports de service**, cliquez sur **Préparer un rapport** : la période est proposée à la
   suite du dernier rapport. Lisez les chiffres, écrivez votre analyse, puis cliquez sur **Enregistrer et
   émettre le rapport** une fois la période terminée. Téléchargez le PDF et remettez-le vous-même au
   client : rien n'est envoyé automatiquement.
4. Dans l'onglet **Revues de service**, planifiez la réunion avec le client. Après la réunion, remplissez
   les participants, les constats et les décisions. Dans l'onglet **Actions décidées**, créez une
   non-conformité par action à suivre. Terminez par **Enregistrer et clore la revue**.

Un rapport émis et une revue close ne se modifient plus et ne se suppriment plus ; le compte rendu signé se
joint dans l'onglet **Documents**.

**Pourquoi un chiffre est-il « inconnu » ?** Parce que le client n'est pas une entité GLPI, que vous ne
voyez pas toutes ses entités ou que vous n'avez pas le droit de lire ces objets. La raison est écrite à
côté. Un ticket sans échéance compte aussi comme inconnu, et le résultat d'un SLA n'est donné que si ces
tickets ne peuvent pas le changer. La disponibilité des services s'affiche « non suivie ».

Les sous-entités d'un client sont comptées si vous le demandez, sauf celles qui ont leur propre accord.
Les échéances arrivent dans **Mon espace GRC** du responsable de l'accord. Les valeurs proposées à la
création se règlent dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre
**Accords de service : valeurs proposées**.
