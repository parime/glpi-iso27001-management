### Intégrer la sécurité dans un projet

L'onglet **Sécurité** d'un projet GLPI (Outils > Projets) dit quel niveau de sécurité il faut, ce qui
reste à faire et si le RSSI a donné son accord. Il sert de preuve pour la mesure A.5.8.

1. Ouvrez le projet, onglet **Sécurité**, et répondez aux questions. Cliquez sur **Calculer le niveau de
   sécurité** : la réponse la plus exigeante donne le niveau (aucun, léger ou complet).
2. Cliquez sur **Créer les tâches de projet**. Chaque exigence du niveau devient une tâche du projet, à
   attribuer et à planifier comme les autres. Relancer l'action ne crée que les tâches manquantes.
3. D'après vos réponses, reliez l'**application**, le **fournisseur** ou la **fiche de traitement** :
   l'onglet montre s'ils sont approuvés ou évalués. **Ouvrir une AIPD pour ce projet** crée la fiche du
   registre des traitements et son AIPD.
4. **Ajouter un risque de ce projet au registre** crée le risque dans l'entité du projet ; le projet
   devient une action de son plan de traitement.
5. À chaque jalon (cadrage, conception, avant mise en service), un membre du groupe RSSI vise, vise avec
   réserves ou refuse. Si des tâches du jalon ne sont pas terminées, seul un visa avec réserves ou un
   refus est possible, avec un motif. Les jalons prêts à viser apparaissent dans **Mon espace GRC**.

Dès qu'un jalon est visé, les réponses sont verrouillées ; le RSSI peut rouvrir le dernier visa, et la
décision d'origine reste dans la liste. Si le RSSI est absent, son suppléant déclaré dans GLPI vise à sa
place quand « Visa de sécurité des projets » fait partie des décisions délégables.

Les types de projet concernés, les questions et les exigences se règlent dans **Configuration > Plugins >
GRC Manager**, onglet **Mesures, audits et preuves**, cadre **Sécurité dans les projets**. Le groupe RSSI se choisit dans les
rôles du SMSI. Il faut le droit de voir le projet et le droit du plugin sur la rubrique de la sécurité du
parc ; sans droit de modification, l'onglet se lit seulement.
