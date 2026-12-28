### Faire valider une cotation pendant l'absence d'un valideur

Quand le seul valideur d'une étape est en congé, les modifications de cotation ne restent pas
bloquées : son suppléant tranche pour son compte, avec le même mécanisme que les autres décisions
délégables.

1. L'administrateur ouvre **Configuration** de GRC Manager, onglet **Personnes**, et dans l'encadré
   **Délégation pendant une absence** coche **Validation de la cotation des risques**, puis clique
   sur **Sauvegarder**.
2. Avant de partir, le valideur ouvre ses **Préférences** dans GLPI, onglet **Suppléants
   autorisés**, choisit son suppléant et indique la **Date de début de substitution** et la **Date
   de fin de substitution**.
3. Pendant l'absence, le suppléant est prévenu comme les valideurs de l'étape et retrouve la demande
   dans **GRC > Mon espace**, marquée **Pour le compte de ...**. Dans l'onglet **Validation de la
   cotation** du risque, il valide l'étape ou la refuse avec un motif.

Exemple fictif : Vera Valideuse, seule membre du comité des risques, est absente du 1er au 15 août ;
Simon Suppleant valide à sa place la hausse de probabilité de la panne de climatisation.
L'historique de la demande indique « Simon Suppleant pour le compte de Vera Valideuse ».

L'auteur de la demande ne la valide jamais, même comme suppléant ou pour le compte d'un absent, et
une même personne ne tranche pas deux étapes, en son nom ou par délégation. Chaque décision du
suppléant figure aussi dans la page **Organisation du SMSI > Responsabilités > Décisions déléguées**
et dans le journal d'audit du plugin.
