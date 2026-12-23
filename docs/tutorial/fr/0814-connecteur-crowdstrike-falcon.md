### Relier CrowdStrike Falcon (lecture seule) pour les alertes et la couverture du parc

Si vos postes sont protégés par CrowdStrike Falcon, le plugin peut lire, sans jamais rien modifier
chez CrowdStrike, les postes (avec la version de leur capteur) et les alertes, comme les
connecteurs SentinelOne, Sophos Central et ESET PROTECT.

1. Dans la console Falcon, ouvrez **Support and resources > API clients and keys** et ajoutez un
   client d'API pour GLPI. Cochez seulement la lecture (**Read**) de **Hosts** et d'**Alerts**.
   Copiez l'identifiant du client et le secret : le secret n'est affiché qu'une fois.
2. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur
   CrowdStrike Falcon** : choisissez le **cloud** de votre console (US-1, US-2, EU-1, US-GOV-1),
   saisissez l'identifiant du client et le secret, choisissez l'entité des alertes dont
   l'ordinateur n'est pas reconnu, puis **Enregistrer**. Le secret est chiffré avec la clé de GLPI
   et n'est plus jamais affiché.
3. Cliquez **Tester la connexion** : le tableau « Avant de commencer » montre l'état de chaque
   lecture (jeton, postes, alertes). Un droit absent y est signalé en clair.
4. Activez **Lire automatiquement CrowdStrike Falcon** pour une lecture toutes les heures, ou
   lancez une lecture avec **Récupérer maintenant** dans Assistance > Incidents de sécurité >
   **Import des alertes EDR**.
5. Sur cette même page, la carte **Alertes CrowdStrike Falcon à vérifier** liste les alertes, avec
   la tactique et la technique MITRE ATT&CK quand CrowdStrike les donne. Cochez celles qui méritent
   un incident et cliquez **Créer les incidents des alertes choisies** : l'incident reprend
   l'ordinateur rapproché. Les autres peuvent être écartées. Les postes de CrowdStrike sans
   ordinateur GLPI sont listés en dessous pour les rapprocher dans l'inventaire.
6. Sur les mesures A.8.7 et A.8.16 de la SoA, le cadre **Couverture CrowdStrike Falcon** donne la
   part des ordinateurs vus par la console dans les 7 derniers jours et les postes qu'elle ne voit
   plus. L'onglet **Sécurité 360°** de l'ordinateur montre son état.

Aucune action n'est envoyée aux postes : pas d'isolement, pas de changement d'état des alertes.
