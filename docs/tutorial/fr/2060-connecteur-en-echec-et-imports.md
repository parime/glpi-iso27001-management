### Être prévenu d'un connecteur en échec, refaire ou annuler un import

**Un message quand un connecteur échoue.**

1. Ouvrez **Configuration**, onglet **Connecteurs**. Sous le tableau de l'état des connecteurs, cochez **Prévenir au
   premier échec d'une lecture automatique**, puis enregistrez.
2. Cliquez sur **Destinataires et texte : Échec** pour choisir qui est prévenu. Par défaut, c'est le groupe RSSI. Un
   destinataire ne reçoit rien s'il n'a pas le droit de lire la page du connecteur dans son entité.
3. Faites de même pour **Lecture rétablie**.

Vous recevez un seul message par panne, puis un autre quand la lecture fonctionne de nouveau. GRC vérifie toutes les
quinze minutes. Une panne déjà en cours quand vous activez l'alerte est signalée au premier passage. Un outil lu
seulement sur clic, ou dont la lecture automatique est arrêtée, n'est jamais signalé.

**Des colonnes que GRC ne reconnaît pas.** À l'import d'un export d'EDR ou des résultats d'une simulation
d'hameçonnage, choisissez la colonne de chaque champ et laissez cochée la case **Garder ces colonnes pour le prochain
import**. Au fichier suivant, vos choix sont déjà faits : vérifiez, changez au besoin, importez. Le bouton **Utiliser
plutôt la reconnaissance automatique** revient à la proposition de GRC.

**Un mauvais fichier dans le registre des risques.**

1. Ouvrez **Risques**, puis la page d'import. En bas, **Derniers imports** donne la date, le fichier et la personne.
2. Cliquez sur **Voir ce qui peut être annulé**. Rien n'est supprimé à cette étape : vous lisez la liste des risques qui
   seront supprimés, et celle des risques gardés avec la raison.
3. Cliquez sur **Annuler l'import** et répondez à la question.

Un risque modifié depuis, ou auquel on a ajouté une action, un document ou un ticket, est gardé. Les risques qui
existaient avant et que le fichier a modifiés gardent leurs nouvelles valeurs : les anciennes sont dans leur onglet
**Historique**. La suppression est définitive.
