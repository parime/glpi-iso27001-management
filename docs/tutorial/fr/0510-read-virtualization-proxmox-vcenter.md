### Lire la virtualisation dans Proxmox VE et vCenter (mesures A.5.9 et A.8.14)

Le plugin lit **en lecture seule** les hôtes, les clusters et les machines virtuelles (VM) de
Proxmox VE et de vCenter, pour les comparer à l'inventaire GLPI, signaler les instantanés anciens et
vérifier la haute disponibilité des VM critiques. Rien n'est jamais lancé ni modifié dans les
hyperviseurs. L'inventaire ESX natif de l'agent GLPI n'est pas remplacé.

1. Dans Proxmox VE, menu **Datacenter > Permissions > API Tokens**, ajoutez un jeton à un utilisateur
   (case **Privilege Separation** cochée), puis dans **Datacenter > Permissions** donnez à ce jeton le
   rôle **PVEAuditor** sur le chemin `/`. Dans vCenter (vSphere 7.0 Update 2 ou plus récent), créez un
   utilisateur avec le rôle **Read-only** sur l'inventaire.
2. Dans GLPI, ouvrez Configuration > Plugins > GRC Manager, onglet **Connecteurs**, cadre
   **Virtualisation : Proxmox VE et vCenter (lecture seule)**, et cliquez sur **Ajouter un serveur
   Proxmox VE** ou **Ajouter un serveur vCenter**. Donnez un nom à la connexion (par exemple « Proxmox
   site A »), saisissez l'adresse (par exemple `https://pve.example.test:8006`), l'identifiant du jeton
   (`utilisateur@royaume!nom`) et son secret, ou le compte vCenter et son mot de passe, puis **Ajouter
   la connexion** et **Tester la connexion**. Le secret et le mot de passe sont chiffrés et jamais
   réaffichés. Un hyperviseur sur une adresse interne doit être autorisé dans **Connexions sortantes**.
   Ajoutez une connexion par serveur Proxmox VE autonome ou par vCenter non lié : chacune a son bouton
   de test, le bilan de sa dernière lecture et, si besoin, sa propre entité de rangement. **Supprimer
   la connexion** efface aussi les hôtes et VM lus par elle.
3. Ouvrez **Parc > Sécurité du parc**, groupe **Supervision**, onglet **Virtualisation**, et cliquez
   sur **Lire maintenant**. Le module n'apparaît qu'une fois un hyperviseur configuré.
4. Le cadre **Absentes de GLPI** liste les VM qu'aucun ordinateur ne représente (rapprochement par
   l'identifiant SMBIOS, puis par le nom, le nom d'hôte ou l'adresse IP) : installez-y l'agent GLPI ou
   déclarez-les.
5. Le cadre **Instantanés anciens** liste les VM Proxmox VE dont le plus ancien instantané dépasse
   l'âge maximal, réglé dans l'onglet **Parc** de la configuration (7 jours par défaut). L'API REST de
   vCenter ne donne pas les instantanés : ils sont indiqués « Non disponible ».
6. Une VM est critique quand son ordinateur a une classification élevée ou est publié sur Internet.
   Les cadres **VM critiques sans haute disponibilité** et **Groupes de VM sur un seul hôte** (même
   processus métier, ou VM critiques d'un cluster) montrent les écarts de la mesure A.8.14.
7. Sur la fiche d'un ordinateur, l'onglet **Virtualisation** montre la VM qui lui correspond ou, pour
   un hôte, les VM qu'il fait tourner.
8. Pour des lectures régulières, cochez **Lire automatiquement chaque jour** : la tâche automatique
   `virtualization` est désactivée après l'installation. Trois indicateurs de risque sont proposés :
   VM absentes de GLPI, VM avec un instantané ancien, VM critiques sans haute disponibilité.
