### Suivre la couverture EDR du parc, quel que soit l'éditeur

Une fois au moins un connecteur EDR lu (SentinelOne, Sophos Central, ESET PROTECT, CrowdStrike
Falcon, Trend Vision One, ou Microsoft Defender for Endpoint par la conformité des postes), le plugin réunit leurs
agents pour répondre à une question simple : quels ordinateurs sont réellement protégés ?

1. Ouvrez Parc > Sécurité du parc > **Couverture EDR** (groupe Supervision). Le premier cadre donne
   la part des **ordinateurs protégés par un agent EDR actif**, toutes sources confondues : un
   ordinateur suivi par deux éditeurs n'est compté qu'une fois, et il suffit qu'un de ses agents
   soit actif. Seuls les ordinateurs de vos entités sont comptés.
2. Les deux cadres suivants comptent les **ordinateurs sans agent EDR** (aucun agent rapproché) et
   les **ordinateurs dont l'agent EDR est inactif** (des agents rapprochés, aucun vu récemment).
3. Le tableau **Sources EDR** indique, pour chaque éditeur, s'il a déjà été lu, son nombre
   d'agents, d'agents actifs et d'ordinateurs couverts. Une source jamais lue n'entre pas dans le calcul ; le
   bouton **Ouvrir les connecteurs** mène aux réglages (onglet Connecteurs de la configuration du
   plugin).
4. Le tableau **Ordinateurs sans agent EDR actif** liste les écarts, agents inactifs d'abord, avec
   l'éditeur et la date du dernier contact. Déployez l'agent sur les ordinateurs qui n'en ont pas et
   vérifiez ceux dont l'agent ne remonte plus ; le taux se met à jour à la lecture suivante des
   connecteurs.
5. Le même taux est disponible comme carte **Couverture EDR du parc (%)** du tableau de bord et
   comme source d'indicateur de risque (KRI) du même nom, pour fixer un seuil et suivre son
   évolution. Rien n'est jamais envoyé aux éditeurs.
