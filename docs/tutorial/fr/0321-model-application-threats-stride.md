### Analyser les menaces d'une application avec STRIDE (mesures A.8.25 à A.8.27)

Pendant l'audit, on demande souvent comment les menaces sont prises en compte dans la conception
d'une application développée en interne. L'onglet **Analyse des menaces** de l'application en
garde la trace. Il faut le droit **Sécurité du parc** et la lecture des applications.

1. Ouvrez l'application fictive « Portail RH » (Parc > Applications), puis l'onglet **Analyse des
   menaces**. Si l'application n'a pas encore de fiche **Développement sécurisé**, un encadré
   propose de la remplir : sans elle, l'analyse ne compte pas dans le registre.
2. Cliquez sur **Ajouter une menace**. Choisissez la **catégorie STRIDE** (usurpation d'identité,
   altération, répudiation, divulgation d'informations, déni de service ou élévation de
   privilèges ; le lien **Catégories STRIDE** ouvre la documentation Microsoft qui les définit),
   indiquez le **composant ou flux** (par exemple « page de connexion »), décrivez la menace, la
   **mesure retenue** et le **statut**. Une mesure en place doit être décrite.
3. Si la menace mérite un suivi dans le registre des risques, choisissez le **risque du registre**
   correspondant. Un risque que vous ne pouvez pas lire n'est pas proposé. S'il n'existe pas
   encore, cliquez sur **Créer un risque** dans la colonne **Risque du registre** de la menace
   (droit de création des risques) : le risque est créé avec le nom de l'application, la catégorie,
   le composant, la menace et la mesure retenue, lié à la menace, et sa fiche s'ouvre pour que vous
   complétiez la cotation.
4. Le bilan en haut de l'onglet compte les menaces par catégorie : une catégorie grisée n'a encore
   aucune menace étudiée. **Modifier** et **Supprimer** agissent sur une ligne.
5. Quand l'analyse est relue (au moins tous les 12 mois et après chaque évolution importante),
   écrivez un commentaire et cliquez sur **Enregistrer une revue aujourd'hui**. La revue garde la
   date, la personne, le nombre de menaces et de menaces ouvertes ; le badge indique la date de la
   prochaine revue, ou une revue en retard.
6. Sur la fiche des mesures A.8.25 à A.8.27 de la SoA, le cadre **Analyse des menaces des
   applications (STRIDE)** compte les applications du registre qui ont une analyse, celles revues
   dans les 12 derniers mois et les menaces encore ouvertes.
7. Pour remettre l'analyse à l'auditeur, cliquez sur **Exporter l'analyse en PDF** au-dessus de la
   liste des menaces. Le rapport reprend le bilan, les menaces par catégorie STRIDE avec leur
   mesure, leur statut et leur risque, et les revues datées.
