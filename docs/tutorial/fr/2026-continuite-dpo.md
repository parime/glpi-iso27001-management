### Faire répondre un approbateur sans droit et confier les dossiers au groupe DPO

**Plans de continuité** (**Assistance > Crise et continuité > Plans de continuité et de reprise**)

1. Liez d'abord les processus couverts au plan. Dans l'onglet **Dépendances**, GLPI propose les éléments dont ils
   dépendent, lus dans la cartographie du système d'information. Cochez ceux à rétablir, puis **Ajouter les éléments
   cochés**. Donnez ensuite l'ordre de reprise : 1 en premier, le même numéro pour deux reprises en parallèle.
2. L'approbateur n'a pas besoin de droit sur la continuité. Il trouve le plan dans **Mon espace GRC**, lit la version
   figée en PDF et répond. S'il est absent, le remplaçant qu'il a déclaré dans ses préférences GLPI répond pour lui, si
   vous avez coché **Approbation d'un plan de continuité** dans les décisions délégables (**Configuration**, onglet
   **Personnes**).

**Vie privée** (**GRC > Vie privée (RGPD)**)

1. Choisissez le groupe du DPO dans **Configuration**, onglet **Personnes**, bloc **Rôles du SMSI**.
2. Une nouvelle demande de droits ou une nouvelle violation propose ce groupe comme **groupe chargé**. Tant que personne
   n'est nommé, le dossier apparaît dans **Mon espace GRC** de chaque membre du groupe qui peut le lire.
3. Dans l'onglet **AIPD** d'un traitement, un membre du groupe DPO clique sur **Signer l'avis** une fois l'avis
   enregistré. Si l'analyse change ensuite, la signature est retirée.

**Courriels** : dans **Configuration > Notifications**, activez ceux que vous voulez. Ils sont livrés désactivés :
approbation demandée, décision, plan à revoir, nouvelle demande ou violation, échéance proche ou dépassée. Un courriel
ne part qu'à une personne qui peut lire l'élément. Ceux de la vie privée ne citent jamais de personne. Si une
notification plus ancienne n'a pas le groupe DPO, le bloc **Rôles du SMSI** propose de l'ajouter.
