### Recevoir les signalements de risques et d'incidents des fournisseurs

Un fournisseur ou un partenaire voit souvent avant vous un risque qui vous touche : une
vulnérabilité dans son produit, une panne, une fuite de données chez lui. Il peut vous le signaler
par un lien personnel, sans compte GLPI, si vos fournisseurs peuvent joindre votre GLPI.

1. Un administrateur du plugin active **Signalement de risques et d'incidents par les
   fournisseurs** dans l'onglet **Général** de la configuration du plugin, juste après le lien des
   questionnaires. La fonction est désactivée par défaut : la page publique répond alors « page
   introuvable ».
2. Ouvrez le fournisseur dans **Gestion > Fournisseurs**, onglet **Signalements des
   fournisseurs**. Choisissez la durée de validité (90 jours par défaut, 365 au plus) et le nombre
   d'envois autorisés, puis cliquez sur **Créer un lien**. Copiez le lien affiché : il n'est montré
   qu'une fois, GLPI n'en garde qu'une empreinte.
3. Envoyez-le au fournisseur. Sa page lui demande s'il signale un risque ou un incident, un titre,
   une description, la gravité qu'il lui donne et, s'il le souhaite, une personne à contacter. Elle
   n'accepte aucune pièce jointe et ne montre rien de vous, pas même le nom du fournisseur.
4. Les signalements reçus attendent dans **Gestion > Sécurité des fournisseurs > Signalements des
   fournisseurs** (bouton **Trier les signalements** de l'onglet). Chacun porte un badge
   **Risque** ou **Incident**, la gravité ressentie et l'avertissement : c'est une déclaration à
   vérifier, jamais une preuve.
5. Pour chaque signalement, cliquez sur **Créer le risque** (un risque fournisseur rattaché à ce
   fournisseur, à compléter), **Créer l'incident** (un incident de sécurité de source « Fournisseur
   ou partenaire », lié au fournisseur, à qualifier), **Rattacher** à un risque existant du même
   fournisseur (le risque n'est pas modifié) ou **Rejeter** avec un motif. Rien n'est créé ni
   modifié avant ce clic.
6. Un lien se révoque à tout moment (bouton **Révoquer** de l'onglet). Le journal d'audit sécurité
   garde la création, chaque ouverture, chaque signalement reçu, chaque révocation et chaque
   décision.
