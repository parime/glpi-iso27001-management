### Fixer les durées de conservation et suivre les données à échéance (RGPD)

Le RGPD demande de ne pas garder les données personnelles plus longtemps que nécessaire. Le référentiel
des durées dit, pour chaque catégorie de données, combien de temps, à partir de quand et pourquoi.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes**, cadre
   **RGPD : durée de conservation de chaque catégorie de données personnelles**. Cliquez sur **Charger le
   jeu de départ** : il ajoute des lignes à votre entité active, sans toucher à celles qui existent.
2. Ouvrez chaque ligne avec **Modifier**. Vérifiez la durée, le point de départ et le texte de référence,
   adaptez-les, puis remplissez **Validée par votre organisme le**. Le jeu de départ est une base à
   valider, pas un avis juridique. Une ligne marquée **Durée à fixer** n'a pas de durée officielle
   vérifiée : c'est à votre organisme de la décider.
3. Pour suivre des données de GLPI, choisissez **Données GLPI listées** : tickets clos, comptes désactivés
   ou documents d'une rubrique.
4. Sur la fiche d'un traitement du registre, choisissez les lignes qui s'y appliquent dans **Référentiel
   des durées de conservation**. Le texte libre reste en complément.
5. Dans la rubrique **Vie privée (RGPD)**, page **Durées de conservation des données**, cliquez sur **Voir
   les données à échéance**. La liste commence par les plus anciennes.
6. Un élément doit être gardé plus longtemps (contentieux, gel légal) ? Cliquez sur **Enregistrer une
   exception**, donnez la justification et, si vous la connaissez, la date de fin. L'élément quitte la
   liste jusqu'à cette date ; l'onglet **Exceptions** les montre toutes.

Effacer les données à échéance est facultatif et désactivé par défaut. Une personne lance chaque opération ;
rien n'est jamais automatique.

1. Dans le même cadre de la configuration, cochez **Autoriser l'effacement des données à échéance**.
2. Dans **Administration > Profils**, onglet du plugin, donnez le droit **Effacer les données qui ont dépassé
   leur durée de conservation (RGPD)** aux seules personnes chargées de ce travail : personne ne l'a au
   départ, pas même le Super-Admin.
3. La ligne doit être validée par votre organisme et prévoir **Suppression** pour des documents, ou
   **Anonymisation** pour des comptes désactivés.
4. Dans la liste des données à échéance, cliquez sur **Préparer l'effacement de cette page (aperçu)**. L'aperçu
   montre ce qui sera traité et ce qui est gardé, avec la raison : exception en cours, élément cité par un
   registre, une approbation, un incident ou une violation, document utilisé par un autre plugin ou joint à un
   ticket, un problème ou un changement qui n'est pas clos, compte encore présent dans l'annuaire. Sous chaque
   document, l'aperçu dit à quoi il est encore joint (type et nombre) : contrat, matériel, base de connaissances.
5. Vérifiez la liste, cochez la confirmation et validez dans l'heure. Seule cette liste est traitée ; un
   élément modifié entre-temps est écarté. Le procès-verbal reste dans la page, sans aucun nom.

Un compte cité par une décision (approbation, acceptation d'un risque, revue, incident) est gardé. Un compte
qui figure seulement dans des prises de connaissance, des formations ou des réunions ne l'est pas : l'aperçu en
donne le nombre ; après l'anonymisation, ces lignes restent, mais le nom disparaît. Si vous devez prouver qui a
suivi une formation, exportez ces lignes avant de confirmer.

Avec GLPI 12, GLPI redemande votre mot de passe avant d'ouvrir la liste des comptes, puis toutes les 15 minutes.
L'opération continue ensuite ; un aperçu déjà préparé n'est pas perdu.

Pour un compte, l'aperçu nomme les autres plugins qui le mentionnent, mais GRC Manager ne peut pas savoir s'ils
s'en servent comme preuve, par exemple la signature d'un bon de remise. Vérifiez ces comptes et exportez les
documents signés avant de confirmer : le nom de la personne y sera perdu aussi.

Si GRC Manager ne peut pas lire tout ce qui utilise un élément, rien n'est effacé et un message le dit. Une
opération interrompue (panne, délai dépassé) est marquée **Interrompue** : son procès-verbal montre les éléments
non traités. Elle ne reprend jamais ; préparez un nouvel aperçu.

Les documents vont à la corbeille de GLPI, où ils restent récupérables tant que vous ne la videz pas.
L'anonymisation d'un compte est définitive ; ses tickets et leurs statistiques restent. Les tickets
eux-mêmes ne sont que listés.

La mesure A.5.34 montre la part des échéances traitées dans les 90 jours. Ce délai est un choix de GRC Manager,
pas une règle du RGPD, qui demande seulement de ne pas garder les données plus longtemps que nécessaire.

Désinstaller le plugin supprime aussi les procès-verbaux. Avant de désinstaller, ouvrez chacun d'eux dans le
cadre **Procès-verbaux d'effacement** et imprimez-le, ou enregistrez-le en PDF, avec votre navigateur.

La liste elle-même ne change rien. Elle ne montre que les éléments que vous pouvez lire dans vos
entités ; les tickets demandent le droit de voir tous les tickets. GLPI ne garde pas la date de
désactivation d'un compte : la durée part de sa dernière modification. Une exception en cours sur un compte
bloque aussi son anonymisation depuis une demande d'effacement.
