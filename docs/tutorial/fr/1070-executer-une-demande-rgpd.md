### Exécuter une demande d'accès ou d'effacement (RGPD) dans GLPI

Une demande d'exercice des droits suit son délai dans le registre ; l'onglet **Exécution dans
GLPI** de la demande aide à la traiter.

1. Ouvrez la demande, onglet **Exécution dans GLPI**. Vérifiez l'identité de la personne, puis
   choisissez son **Compte GLPI** et enregistrez. Si elle n'a pas de compte, il n'y a rien à faire
   dans GLPI.
2. Le cadre **Où la personne apparaît** compte ses données par catégorie, dans les entités de votre
   session : fiche, tickets, suivis, documents, matériel attribué, réservations, historique, et les
   enregistrements du plugin (accusés de lecture des politiques, formations...). Chaque lien ouvre
   le détail.
3. **Droit d'accès** : **Joindre le rapport (PDF)** ajoute à la demande, onglet Documents, un
   rapport lisible de ses données ; **Télécharger les données (JSON)** donne le même contenu pour une
   machine. Ces fichiers contiennent des données personnelles : ne les envoyez qu'à la personne, par
   un canal sûr. Le rapport joint pourra être ouvert par toute personne qui peut lire cette
   demande.
4. **Droit à l'effacement** (demande de type « Effacement ») : **Préparer l'anonymisation
   (aperçu)** montre ce qui sera modifié et ce qui sera gardé, avec la raison. Rien n'est fait à
   cette étape. Si le compte vient d'un annuaire (LDAP), retirez d'abord la personne de l'annuaire.
5. Cochez la case de confirmation, et au besoin **Passer aussi la demande à « Répondue »**, puis
   **Anonymiser le compte**. Les tickets et le matériel gardent leurs liens ; le compte est
   désactivé et renommé selon le modèle réglé dans **Configuration > Plugins > GRC Manager**, onglet
   **Personnes**. Un rapport est joint à la demande et l'action est tracée dans le journal d'audit.

L'identifiant et les noms de la personne, actuels et passés, sont remplacés dans l'historique de GLPI. Dans le
journal des événements, seules les phrases écrites par GLPI en anglais ou dans votre langue le sont. Les phrases
d'une autre langue ou d'un plugin, et les fichiers journaux du serveur, ne changent pas : GLPI supprime les
événements anciens selon sa propre durée, et votre administrateur gère les fichiers.

Il faut le droit de modifier la demande et celui de lire les comptes utilisateurs de GLPI ; sans ce dernier, l'onglet
le dit et ne montre rien de la personne. L'anonymisation exige aussi la suppression définitive
dans le registre RGPD et le droit de modifier le compte.
