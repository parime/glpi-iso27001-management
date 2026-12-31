### Ouvrir un canal de signalement anonyme (A.6.8, directive (UE) 2019/1937)

Une personne qui constate une fuite de données, une fraude ou un harcèlement doit pouvoir le signaler
sans craindre d'être reconnue. Le canal d'alerte anonyme est une page servie par GLPI, sans compte :
elle ne garde ni adresse IP, ni navigateur, ni nom. Il est fermé tant qu'un administrateur ne l'a
pas ouvert.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Général**, bloc
   **Canal d'alerte anonyme**. Il lit l'encadré sur l'anonymat, choisit l'**entité qui reçoit les
   signalements**, écrit si besoin un texte d'accueil (qui traite les signalements, protection des
   auteurs, canaux externes des autorités), coche **Ouvrir le canal d'alerte anonyme** et enregistre.
2. Côté serveur web, désactivez le journal d'accès pour l'adresse de la page, ou gardez-le le moins
   longtemps possible : c'est le seul endroit où l'adresse IP d'un visiteur peut rester. Le plugin,
   lui, ne garde que le **jour** de réception et des messages de l'auteur, jamais l'heure : une heure
   exacte suffirait à retrouver la visite dans ces journaux.
3. Dans **Administration > Profils**, onglet **GRC Manager**, donnez le droit **Signalements du canal
   d'alerte** aux seules personnes chargées de les traiter (lecture, modification, suppression).
   Aucun profil ne l'a par défaut, pas même Super-Admin.
4. Publiez l'**adresse à communiquer** sur votre intranet, avec les règles du canal.
5. Une personne ouvre cette adresse, choisit le sujet, écrit ce qui s'est passé et envoie. Elle
   reçoit un **code de suivi** à noter : il n'est montré qu'une fois et personne ne peut le lui
   redonner.
6. Les gestionnaires reçoivent chaque matin, à partir de 8 h, un courriel interne qui donne seulement le
   nombre de nouveaux signalements et de nouveaux messages de la veille et un lien vers la liste. Un envoi
   immédiat laisserait l'heure exacte de chaque signalement dans la file d'envoi de GLPI. La tâche
   automatique **whistleblowdigest** doit être active (**Configuration > Actions automatiques**) ; un
   encadré le signale, dans les réglages et sur la liste, si elle n'a pas tourné depuis un jour. Dans
   **GRC > Organisation du SMSI > Signalements d'alerte**, ils voient les badges des délais :
   **accusé de réception sous 7 jours**, **retour d'information sous 3 mois**.
7. Sur la fiche, **Accuser réception**, puis **Répondre à l'auteur** (cochez la case quand le
   message l'informe des suites données) et **Clore le signalement** avec son issue. L'auteur lit
   tout avec son code, sans voir votre nom.
8. Si le signalement relève de la sécurité, **Créer un incident de sécurité** ou **Créer un risque** :
   relisez le texte et retirez tout détail qui pourrait identifier l'auteur avant de créer.

**En cas d'affluence.** Le canal reste ouvert : au-delà de 60 signalements en une heure, les suivants
sont acceptés et portent le badge **À modérer** (filtre en tête de la liste, bouton **Marquer comme
vérifié** sur la fiche) ; le courriel du lendemain le dit une fois. Un envoi n'est refusé qu'au-delà de
10 signalements par heure depuis la même adresse, ou de 1 000 par heure au total.

**Serveur derrière un mandataire (proxy inverse).** La limite par adresse compte l'adresse que le serveur
web donne à PHP. Si c'est celle du mandataire, tous les visiteurs partagent la même limite. Réglez la
vraie adresse dans le serveur web, en ne faisant confiance qu'à votre mandataire : `mod_remoteip` pour
Apache (`RemoteIPHeader X-Forwarded-For` et `RemoteIPInternalProxy <adresse du mandataire>`),
`ngx_http_realip_module` pour nginx (`set_real_ip_from <adresse du mandataire>` et
`real_ip_header X-Forwarded-For`). GRC Manager ne lit jamais cet en-tête lui-même : n'importe quel
visiteur peut l'écrire.

Chaque consultation et chaque action est inscrite au journal d'audit, au nom du gestionnaire.
Supprimez un signalement clos dès qu'il n'est plus utile de le garder.
