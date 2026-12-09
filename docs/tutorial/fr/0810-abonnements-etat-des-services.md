### Prévenir les utilisateurs abonnés quand un service change d'état

Une fois l'état des services en place ({{step:0800-etat-des-services}}), les utilisateurs
peuvent demander à être prévenus par e-mail des pannes et du retour à la normale.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Risques et incidents**, bloc **État des
   services**, cochez **Permettre aux utilisateurs de s'abonner aux services** puis
   **Sauvegarder**. Vérifiez que les notifications par courriel de GLPI sont actives
   (**Configuration > Notifications**).
2. Un utilisateur clique sur **Me prévenir des changements** à côté d'un service : dans le bandeau
   de son accueil, sur la page **Mes abonnements aux services** (lien sous le bandeau, ou onglet de
   ses préférences) ou sur l'onglet **État des services**. Il ne voit que les services de ses
   entités et se désabonne en un clic.
3. Quand vous changez l'état d'un service (panne, perturbation, maintenance, retour à
   l'opérationnel), ses abonnés reçoivent la notification **Changement d'état d'un service**, avec
   le message court. Le nombre d'abonnés est affiché à côté de chaque service.
4. Pour adapter le texte de l'e-mail, modifiez le modèle **GRC Manager - Changement d'état d'un
   service** dans **Configuration > Modèles de notifications**.
