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
6. Les gestionnaires reçoivent un courriel interne qui ne contient qu'un numéro et un lien. Dans
   **GRC > Organisation du SMSI > Signalements d'alerte**, ils voient les badges des délais :
   **accusé de réception sous 7 jours**, **retour d'information sous 3 mois**.
7. Sur la fiche, **Accuser réception**, puis **Répondre à l'auteur** (cochez la case quand le
   message l'informe des suites données) et **Clore le signalement** avec son issue. L'auteur lit
   tout avec son code, sans voir votre nom.
8. Si le signalement relève de la sécurité, **Créer un incident de sécurité** ou **Créer un risque** :
   relisez le texte et retirez tout détail qui pourrait identifier l'auteur avant de créer.

Chaque consultation et chaque action est inscrite au journal d'audit, au nom du gestionnaire.
Supprimez un signalement clos dès qu'il n'est plus utile de le garder.
