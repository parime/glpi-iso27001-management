### Added

- **RGPD : exécuter une demande d'accès ou d'effacement dans GLPI** (issue #1824, articles 15 et
  17). Nouvel onglet **Exécution dans GLPI** sur la demande d'exercice des droits : on y choisit le
  compte GLPI de la personne concernée et l'on voit où elle apparaît, par catégorie avec un compteur
  et un lien (fiche, adresses, groupes et habilitations, tickets, problèmes et changements comme
  demandeur, technicien, observateur ou rédacteur, suivis et tâches, documents, matériel attribué,
  réservations, notes, articles, historique, enregistrements du plugin GRC), dans les entités de la
  session.
  - Droit d'accès : rapport PDF des données joint à la demande (document lisible seulement avec le
    droit RGPD et l'entité de la demande) et export JSON téléchargé à la demande, sans mot de passe
    ni jeton.
  - Droit à l'effacement : page d'aperçu de l'anonymisation (ce qui sera modifié, avec le nombre
    d'éléments, et ce qui sera gardé, avec la raison), puis exécution après confirmation explicite
    seulement si les données n'ont pas changé depuis l'aperçu. Les liens restent (tickets, matériel,
    statistiques) : le compte est désactivé, son identifiant remplacé selon un modèle réglable
    (Configuration > Plugins > GRC Manager, onglet Personnes), son nom remplacé par un libellé
    neutre, prénom, coordonnées, photo, lien à l'annuaire et secrets de connexion vidés ; ses
    adresses de courriel sont supprimées et son nom est remplacé dans l'historique de GLPI. Un
    rapport horodaté, sans l'identité effacée, est joint à la demande, qui peut passer à « Répondue ».
  - Exige le droit de modifier la demande ; l'anonymisation exige en plus la suppression définitive
    dans le registre RGPD et le droit de modifier le compte. Chaque export et chaque anonymisation
    est tracé dans le journal d'audit et dans la liste des actions de la demande. Aucune tâche
    automatique.
