### Être prévenu quand une sauvegarde attendue n'arrive pas (mesure A.8.13)

Une sauvegarde qui échoue se voit ; une sauvegarde qui ne tourne plus du tout passe souvent
inaperçue. L'alerte compare, toutes les heures, la dernière sauvegarde réussie de chaque actif à son
profil de sauvegarde (voir étape {{step:0910-profils-de-sauvegarde-attendus}}) et envoie une
notification quand elle est en retard. Il faut le droit de la rubrique Sécurité du parc et la
lecture des ordinateurs ; le droit de modifier la rubrique pour activer l'alerte.

1. Définissez d'abord au moins un profil de sauvegarde (par exemple « Serveurs : une sauvegarde
   réussie au moins toutes les 24 heures »). Un actif sans profil n'est pas surveillé.
2. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Alerte quand une
   sauvegarde attendue n'arrive pas**, juste sous les profils.
3. Cochez **Prévenir quand une sauvegarde attendue n'arrive pas**, puis enregistrez. Le badge passe
   à « Alerte activée » et l'action automatique « backupalert » de GLPI est activée (toutes les
   heures).
4. Les destinataires se règlent dans la notification de GLPI « Sauvegarde attendue non arrivée »
   (lien **Choisir les destinataires**) : par défaut le groupe RSSI de GRC Manager, et vous pouvez
   ajouter des profils, des groupes ou des utilisateurs. Chaque destinataire doit pouvoir lire la
   rubrique Sécurité du parc et les ordinateurs de l'entité des actifs cités.
5. À chaque passage, une notification par entité liste les actifs en retard : nom, dernière
   sauvegarde réussie (ou « aucune sauvegarde réussie connue »), fréquence attendue et profil, avec
   un lien vers la page **Couverture des sauvegardes**.
6. Pas de répétition : un retard n'est signalé qu'une fois. Il l'est de nouveau seulement s'il se
   résout (une sauvegarde réussie arrive à temps, ou le profil change) puis revient. Rien n'est
   modifié automatiquement, et aucune sauvegarde n'est lancée.
