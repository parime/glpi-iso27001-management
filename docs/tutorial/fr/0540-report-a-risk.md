### Faire signaler les risques par les collaborateurs, puis les trier

Les collaborateurs voient souvent les risques avant le service informatique : une porte qui ne
ferme plus, un mot de passe affiché sur un écran, un fournisseur en difficulté. Le plugin leur
permet de les signaler sans leur ouvrir le registre des risques (article 6.1.2, mesure A.6.8) :

1. Dans l'interface simplifiée, le collaborateur clique sur l'entrée **GRC Manager** du menu (ou,
   dans l'interface standard, sur l'onglet **Mes signalements de risques** de ses préférences).
2. Il indique **ce qu'il a remarqué** (un titre court), **décrit la situation** et choisit la
   **gravité qui lui semble** la plus juste (« Je ne sais pas » est accepté), puis clique sur
   **Envoyer mon signalement**.
3. Il retrouve sous le formulaire ses seuls signalements, avec leur état : « Reçu, en attente
   d'examen », « Pris en compte » ou « Non retenu », et la réponse du responsable des risques.

Dès l'envoi, un courriel « Risque signalé à trier » prévient les personnes qui peuvent trier dans
l'entité du signalement, c'est-à-dire celles dont le profil permet de lire, créer et modifier les
risques. Le signalement attend aussi dans leur **Mon espace GRC** et sous **Ce qui vous attend**, sur
l'accueil de la rubrique Risques, jusqu'à ce que l'une d'elles décide. Par défaut, le message ne donne que le numéro,
la date, l'entité et le lien, comme les autres messages des registres sensibles.

Le responsable des risques ouvre **Risques > Risques signalés**. Les signalements à trier viennent
en premier, les plus graves d'abord. Pour chacun :

- **Accepter** crée un risque « identifié » avec le titre et la description du signalement, dans
  l'entité de son auteur, puis ouvre sa fiche pour compléter le propriétaire, la vraisemblance et
  l'impact ;
- **Rattacher** relie le signalement à un risque déjà connu, sans modifier ce risque ;
- **Rejeter** exige un motif, que l'auteur lira.

La décision est définitive. L'auteur reçoit un courriel avec la décision et la réponse, et l'onglet **Risques signalés** de
chaque risque montre à l'auditeur les signalements qui l'ont fait naître ou qui lui ont été
rattachés. La file ne demande que la lecture du registre des risques ; trier demande le droit de
créer et de modifier les risques.

Pour l'administrateur : ces courriels demandent que les notifications par courriel de GLPI soient
activées. Les notifications **GRC Manager - Risque signalé à trier** et **GRC Manager - Votre
signalement de risque a été examiné** sont actives dès l'installation ou la mise à jour ; leur texte,
leurs destinataires et leur activation se règlent dans **Configuration > Notifications**. Un
destinataire ajouté à la première ne la reçoit que s'il peut lire le registre des risques dans l'entité
du signalement.
