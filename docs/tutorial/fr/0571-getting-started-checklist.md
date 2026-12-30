### Suivre la liste de démarrage de la configuration

Juste après l'installation, ouvrez **Configuration > Plugins > GRC Manager** : l'onglet **Général**
commence par la **liste de démarrage**. Elle résume les réglages à faire avant d'utiliser le plugin,
avec un pourcentage d'avancement :

1. **Choisir les normes à gérer** : sur une installation neuve, la liste commence par les cases des
   normes (ISO/IEC 27001, ISO 9001, ISO 14001, ISO 45001, TAPA, RGPD). Cochez celles que vous gérez,
   puis cliquez sur **Confirmer les normes**. Gardez-en au moins une : sans aucune case cochée, rien
   n'est modifié et un message le signale. Le choix est celui de l'encadré **Normes actives**, plus
   bas dans le même onglet ; une fois l'étape faite, ses normes s'affichent en badges et le bouton
   **Ouvrir le réglage** mène à cet encadré pour les modifier. Après une mise à jour, l'étape est
   déjà faite : vos normes restent celles que vous utilisiez.
2. **Choisir les référentiels** : cochez ceux que suit votre organisation et enregistrez.
3. **Valider la matrice des risques** : relisez la grille probabilité x impact, sa taille et ses
   libellés, puis enregistrez-la, même sans changement.
4. **Donner les droits à un profil** : seul Super-Admin utilise le plugin après l'installation ;
   ouvrez un profil, puis son onglet GRC Manager.
5. **Choisir le groupe RSSI** : ses membres voient tous les audits et leurs documents.
6. **Tester au moins un connecteur** (SentinelOne, un NMS comme Zabbix, OpManager, LibreNMS, PRTG ou Centreon, Uptime Kuma, GitHub ou GitLab,
   endoflife.date) : l'étape est faite après une première lecture réussie.
7. **Cadrer la SoA** : répondez à toutes les questions de l'écran **Cadrage de la SoA**, dans le
   menu GRC.

Les étapes suivent les normes choisies. Sans ISO/IEC 27001 (ISO 9001 seule, par exemple), la liste
ne demande ni le groupe RSSI, ni le test d'un connecteur, ni le cadrage de la SoA ; l'étape
**Choisir le groupe de chaque rôle** les remplace : donnez un groupe à chaque rôle proposé par vos
normes (responsable du système de management, DPO avec le RGPD).

À part le choix des normes, chaque étape est lue dans l'existant : la liste ne modifie rien. Le bouton **Ouvrir le réglage**
mène à l'onglet concerné. Une fois tout fait, la liste se replie sur une ligne. La page de
configuration ne contient que des réglages : les registres et tableaux de bord sont dans le menu.
