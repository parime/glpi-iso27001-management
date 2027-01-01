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

**Un mauvais fichier importé.** Registre des risques, déclaration d'applicabilité, référentiel personnalisé, alertes
EDR / XDR, simulation d'hameçonnage, SBOM ou VEX : la marche à suivre est la même.

1. Ouvrez la page où vous avez importé le fichier. En bas, **Derniers imports** donne la date, le fichier et la
   personne. Pour un référentiel, cette liste est en bas de la page **Évaluation par référentiel**.
2. Cliquez sur **Voir ce qui peut être annulé**. Rien ne change à cette étape. Vous lisez trois listes : ce qui sera
   supprimé, ce qui sera remis comme avant (ancienne et nouvelle valeur de chaque champ), et ce qui sera gardé avec la
   raison.
3. Cliquez sur **Annuler l'import** et répondez à la question.

Un élément ajouté par l'import part seulement si personne n'y a touché : modifié, évalué ou relié à autre chose depuis,
il est gardé. Un champ modifié par l'import retrouve son ancienne valeur seulement s'il a encore celle du fichier. Il
faut le droit de supprimer pour supprimer, et le droit de modifier pour remettre une valeur. La suppression est
définitive.

| Import | Ce que fait l'annulation |
| --- | --- |
| Registre des risques | Supprime les risques ajoutés ; remet les champs, les mesures et les actifs des autres. Un champ qui demande une signature ou une validation se change depuis la fiche du risque. |
| Déclaration d'applicabilité | Remet les anciennes valeurs de chaque mesure. Rien n'est supprimé. |
| Référentiel personnalisé | Supprime le référentiel ajouté, sauf s'il est activé, évalué ou relié à une preuve. Pour une nouvelle version, revient à la précédente exigence par exigence. |
| Alertes EDR / XDR | Supprime les incidents créés. Un incident existant que le fichier a complété reste tel quel. |
| Simulation d'hameçonnage | Vide la campagne, qui reste. Impossible si le fichier a remplacé des résultats plus anciens : ces données personnelles ne sont pas gardées en double, importez le bon fichier. |
| SBOM et VEX | Supprime la nomenclature et ses déclarations VEX ; remet les déclarations remplacées. |

Une mesure de la déclaration d'applicabilité a maintenant un onglet **Historique** : il garde chaque valeur remplacée,
par un import, par son annulation ou à la main.
