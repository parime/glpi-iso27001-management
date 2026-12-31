### Informer les utilisateurs pendant une panne (état des services)

Pendant une panne, des dizaines d'utilisateurs ouvrent le même ticket. L'état des services
(« météo des services ») leur montre ce qui ne fonctionne pas et depuis quand, directement sur la
page d'accueil de l'interface simplifiée.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**, bloc **État
   des services**. Cochez **Afficher l'état des services** et choisissez les **services affichés**
   parmi les processus métier de la BIA (par exemple la messagerie ou l'intranet), puis
   **Sauvegarder**. Reconnectez-vous pour voir le nouvel onglet dans le menu.
2. Ouvrez **Assistance > Crise et continuité**, onglet **État des services**. Chaque service est
   **Opérationnel** tant que personne n'a signalé de problème.
3. Quand une panne est confirmée, cliquez sur **Changer l'état** : choisissez **Panne**,
   **Perturbé** ou **Maintenance**, écrivez un message court (« La messagerie est lente, nos équipes
   s'en occupent ») et liez le **Problème GLPI** qui suit la panne, ainsi que l'incident de sécurité
   s'il y a une crise. Les utilisateurs des entités du service voient aussitôt un bandeau sur leur
   accueil.
4. Si des sondes Uptime Kuma sont reliées au processus métier, la page **suggère** un état ; cliquez
   sur **Appliquer la suggestion** pour la confirmer. Rien ne change sans vous.
5. Quand le Problème lié est résolu, la page propose **Repasser en opérationnel** : un clic, et le
   bandeau disparaît. Le bouton **Historique** garde chaque changement d'état, avec son auteur et
   son message, utile à la revue de l'incident.
6. Pour ne plus avoir à cliquer, cochez dans le même bloc de réglages **Repasser un service en
   opérationnel quand son Problème lié est résolu** (désactivé par défaut). Dès que le technicien
   résout ou clôt le Problème GLPI, le service repasse au vert et ses abonnés reçoivent le courriel
   habituel. Lier un Problème déjà résolu à un service en panne a le même effet. L'historique marque
   ce changement d'un badge **Automatique**.
7. Le champ **Message quand un service est rétabli** contient « Service rétabli » : modifiez-le, ou
   videz-le pour n'afficher aucun message. Il remplace le message de la panne au retour au vert.
8. Chaque changement d'état, fait à la main ou automatique, est aussi inscrit au **journal d'audit de
   sécurité** (action **État d'un service modifié**), avec l'état avant et après.
