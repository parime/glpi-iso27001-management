### Fixer les durées de conservation et suivre les données à échéance (RGPD)

Le RGPD demande de ne pas garder les données personnelles plus longtemps que nécessaire. Le référentiel
des durées dit, pour chaque catégorie de données, combien de temps, à partir de quand et pourquoi.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes**, cadre **RGPD : référentiel des
   durées de conservation**. Cliquez sur **Charger le jeu de départ** : il ajoute des lignes à votre
   entité active, sans toucher à celles qui existent.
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

Cette page ne supprime et n'anonymise rien. Elle ne montre que les éléments que vous pouvez lire dans vos
entités ; les tickets demandent le droit de voir tous les tickets. GLPI ne garde pas la date de
désactivation d'un compte : la durée part de sa dernière modification. Une exception en cours sur un compte
bloque aussi son anonymisation depuis une demande d'effacement.
