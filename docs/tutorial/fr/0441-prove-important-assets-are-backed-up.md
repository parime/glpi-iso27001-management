### Prouver que les actifs importants sont sauvegardés (mesures A.8.13 et A.5.30)

Le plugin compare les machines connues de vos outils de sauvegarde aux ordinateurs et matériels
réseau de GLPI. Il lit seulement : il ne lance aucune sauvegarde ni restauration et ne modifie rien
dans l'outil ni dans GLPI. Il faut le droit du plugin et le droit natif de lecture des ordinateurs.

1. Ouvrez Sécurité technique > **Couverture des sauvegardes**. L'encadré « À quoi sert cette page ? »
   rappelle ce qui est attendu.
2. Avec le bouton **Modifier les réglages** (Configuration > Plugins > GRC Manager, onglet **Parc**),
   cadre **Quels actifs doivent être sauvegardés, et à quelle fréquence ?**, choisissez les actifs
   concernés (par défaut les actifs critiques et les serveurs), l'ancienneté maximale par défaut de
   la dernière sauvegarde réussie (48 heures) et la fréquence attendue des tests de restauration
   (12 mois). L'ancienneté admise d'un actif est le plus petit RPO entre celui de l'actif (onglet de
   classification C/I/D) et ceux des processus métier qui l'utilisent ; sans RPO, la valeur par
   défaut s'applique.
3. Pour **Veeam Backup & Replication**, créez dans la console Veeam un compte dédié avec le rôle
   « Veeam Backup Viewer » (lecture seule), puis, avec le bouton **Régler la connexion** (onglet **Connecteurs** de la
   configuration), saisissez l'adresse du serveur (par exemple
   `https://veeam.exemple.test:9419`), le compte, son mot de passe et la révision de l'API REST.
   Le mot de passe est chiffré avec la clé de GLPI et n'est jamais réaffiché ; **Tester la connexion**
   vérifie le compte sans rien lire. Sur la page des sauvegardes, **Lire maintenant depuis Veeam** lit, sur votre clic seulement, les points de restauration des 31 derniers jours et
   le dernier résultat de chaque travail. Une lecture refusée ou incomplète ne remplace rien. Un
   serveur à adresse interne demande à un administrateur d'autoriser les adresses internes dans la
   page de configuration du plugin, et son certificat doit être reconnu par le serveur GLPI.
4. Pour les autres outils (Acronis, Commvault, Synology Active Backup, Proxmox Backup Server…),
   exportez en CSV la liste des machines protégées avec la date de leur dernière sauvegarde, puis
   importez-la dans **Outils de sauvegarde**. Colonnes reconnues : machine (`host`, `vm`, `device`,
   `client`, `backup-id`…), `ip`, travail, dernière réussite (`last success`, `last backup`,
   `backup-time`), date d'exécution et résultat. Un journal avec une ligne par exécution convient :
   la plus récente de chaque machine compte. Un nouvel import du même outil remplace le précédent.

   Pour un import sans clic, réglez un **dossier surveillé** (onglet **Connecteurs** de la
   configuration, cadre **Couverture des sauvegardes : dossier surveillé** ; droit de modifier la
   rubrique Sécurité du parc et la configuration de GLPI) : un dossier sous le dossier des fichiers de GLPI (par exemple
   `_plugins/grcmanager/backups`), l'**entité** des résultats et l'**outil de sauvegarde**, fixés ici
   et jamais par le fichier. Un export planifié de votre outil y dépose un fichier `.csv` ou `.txt`
   (mêmes colonnes que l'import manuel) ; l'action automatique `backupcoverageimport`, désactivée
   par défaut, l'importe toutes les heures, puis le range dans `imported` ou `rejected`. Chaque
   fichier remplace les résultats précédents de cet outil dans cette entité. Une colonne facultative
   `computers_id` (identifiant de l'ordinateur dans GLPI) passe avant le nom et l'adresse IP ; elle
   est ignorée si l'ordinateur n'existe pas, est à la corbeille ou hors de l'entité réglée. La page
   indique la provenance (dossier surveillé, nom du fichier, date) et le bouton **Importer le dossier
   maintenant** lance un passage tout de suite.

   Les **copies hors ligne** (copies sur bande, support déconnecté) sont la copie qu'un rançongiciel
   ne peut pas chiffrer, le « 1 » de la règle 3-2-1. Ajoutez à l'export une colonne facultative
   `kind` (ou `type`, `copy`) : les valeurs `tape`, `bande`, `offline` ou `hors ligne` désignent une
   copie hors ligne, toute autre valeur une sauvegarde principale. Une copie hors ligne est suivie à
   part : elle ne change jamais l'état ni la date de la sauvegarde principale, ni l'indicateur de
   risque, ni l'alerte, ni l'historique des exécutions. Un import ne remplace que les lignes des
   natures qu'il contient : l'export des copies sur bande d'un outil n'efface pas ses sauvegardes
   principales, et inversement. Dans le même cadre de réglages que l'étape 2, l'**ancienneté
   maximale d'une copie hors ligne** vaut 30 jours par défaut (`0` désactive l'indicateur).
5. La liste **Actifs qui doivent être sauvegardés** commence par ceux qui n'ont aucune sauvegarde,
   puis ceux dont la sauvegarde est trop ancienne, puis ceux dont la dernière tentative a échoué.
   Elle donne l'ancienneté admise et son origine, et le dernier test de restauration repris des
   exercices de reprise : enregistrez le test sur le processus (onglet « Stratégie de reprise ») en
   désignant l'actif testé. Les machines sauvegardées que GLPI ne connaît pas sont listées à part.
   Dès qu'une copie hors ligne a été importée, une colonne **Copie hors ligne** (récente, trop
   ancienne ou aucune) s'ajoute, avec le filtre **Sans copie hors ligne récente**.
6. Sous l'outil de sauvegarde d'un actif, le lien **Historique des exécutions** liste toutes les
   exécutions de sauvegarde importées pour lui, de la plus récente à la plus ancienne : date,
   résultat (badge de couleur), durée et taille quand le fichier les donne (colonnes comme
   `start time`, `end time`, `duration`, `size` ou `transferred`), outil et travail. Chaque import
   (fichier, dossier surveillé ou lecture de Veeam) ajoute ses exécutions et garde les précédentes ;
   réimporter le même fichier n'ajoute rien. L'état de l'actif et l'indicateur de risque restent
   calculés sur la dernière sauvegarde connue. L'historique est conservé 365 jours par défaut :
   modifiez **Conserver l'historique des exécutions (jours)** dans le même cadre de réglages qu'à
   l'étape 2 ; les exécutions plus anciennes sont effacées après chaque import et par l'action
   automatique `backupcoverageimport`. **Supprimer l'import** retire les derniers résultats d'un
   outil, pas l'historique. L'historique suit les mêmes droits que la page.
7. Sur la fiche des mesures A.8.13 et A.5.30, le cadre « Couverture des sauvegardes » montre le taux
   de sauvegardes récentes, les actifs critiques sans sauvegarde récente, les échecs et les actifs
   critiques sans test de restauration récent, et, dès qu'une copie hors ligne a été importée, les
   actifs critiques avec une copie hors ligne récente (par exemple « 3 / 4 ») ; la vue Sécurité 360°
   d'un actif indique la date de sa dernière copie hors ligne. Les indicateurs de risque proposent
   la source « Actifs critiques sans sauvegarde récente (%) ».
