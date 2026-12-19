### Maîtriser les produits et services non conformes (ISO 9001)

Avec ISO 9001 active, la rubrique **Qualité (ISO 9001)** du menu GRC a une page **Éléments de sortie
non conformes** (exigence 8.7 de la norme) : un produit livré ou un service rendu qui ne répond pas
aux exigences est enregistré, puis une personne habilitée décide de ce qu'on en fait, pour qu'il ne
soit ni utilisé ni livré par erreur.

1. Il faut le droit **Qualité, ISO 9001** et l'accès à la norme ISO 9001 (voir
   {{step:0890-equipements-de-mesure}}). Les personnes habilitées à décider ont ces deux droits dans
   l'entité de l'élément.
2. Cliquez sur **Enregistrer un élément non conforme**. Indiquez le **produit ou service** (par
   exemple « Livraison de 20 portables configurés »), au besoin le logiciel, l'application, le
   matériel ou le contrat de GLPI concerné, la **date de détection**, qui l'a détecté, la **quantité
   ou le lot** et une description. Choisissez la **personne habilitée à décider** : elle reçoit la
   notification **Décision attendue sur un élément de sortie non conforme**.
3. La personne habilitée enregistre la **décision** (reprise ou correction, dérogation ou acceptation
   par le client, rebut, retour ou rappel, autre), sa date, sa **justification** et si le **client
   est informé**, puis passe le statut à **Décidé**. Une dérogation ou une autre décision doit être
   justifiée ; une dérogation ou un rappel suppose le client informé.
4. Une fois l'élément traité, passez-le à **Clos**. Un élément ne peut pas être clos sans décision.
5. Si la cause doit être analysée, cliquez sur **Créer la non-conformité** : elle est rattachée à
   ISO 9001, avec l'exigence 8.7, et son action corrective se suit dans le registre des
   non-conformités. Vous pouvez aussi lier une non-conformité existante.

Dans l'onglet **Étalonnage** d'un matériel, un étalonnage **Non conforme** propose **Ouvrir un élément
non conforme**, prérempli, pour vérifier les mesures faites avec l'équipement depuis son dernier
étalonnage conforme. La liste montre un compteur par statut ; ses filtres (statut, décision) et ses
exports CSV et PDF sont ceux de GLPI. La carte **Éléments de sortie non conformes ouverts** peut être
ajoutée au tableau de bord. Rien ne change automatiquement : le statut est toujours choisi par
l'utilisateur.
