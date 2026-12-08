### Suivre la liste de démarrage de la configuration

Juste après l'installation, ouvrez **Configuration > Plugins > GRC Manager** : l'onglet **Général**
commence par la **liste de démarrage**. Elle résume les réglages à faire avant d'utiliser le plugin,
avec un pourcentage d'avancement :

1. **Choisir les référentiels** : cochez ceux que suit votre organisation et enregistrez.
2. **Valider la matrice des risques** : relisez la grille probabilité x impact, sa taille et ses
   libellés, puis enregistrez-la, même sans changement.
3. **Donner les droits à un profil** : seul Super-Admin utilise le plugin après l'installation ;
   ouvrez un profil, puis son onglet GRC Manager.
4. **Choisir le groupe RSSI** : ses membres voient tous les audits et leurs documents.
5. **Tester au moins un connecteur** (SentinelOne, un NMS comme Zabbix, OpManager, LibreNMS ou PRTG, Uptime Kuma, GitHub ou GitLab,
   endoflife.date) : l'étape est faite après une première lecture réussie.
6. **Cadrer la SoA** : répondez à toutes les questions de l'écran **Cadrage de la SoA**, dans le
   menu GRC.

Chaque étape est lue dans l'existant : la liste ne modifie rien. Le bouton **Ouvrir le réglage**
mène à l'onglet concerné. Une fois tout fait, la liste se replie sur une ligne. La page de
configuration ne contient que des réglages : les registres et tableaux de bord sont dans le menu.
