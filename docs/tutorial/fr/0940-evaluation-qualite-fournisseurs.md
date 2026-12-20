### Évaluer les fournisseurs sur la qualité (ISO 9001)

Avec ISO 9001 active, la maîtrise des prestataires externes (exigence 8.4 de la norme) se fait dans la
fiche du fournisseur de GLPI, sans nouveau registre : l'onglet **Qualité** s'ajoute à côté de l'onglet
**Sécurité**, qui garde les questionnaires et les risques fournisseurs.

1. Il faut le droit **Qualité, ISO 9001**, l'accès à la norme ISO 9001 (voir
   {{step:0890-equipements-de-mesure}}) et la lecture des fournisseurs.
2. Ouvrez un fournisseur (**Gestion > Fournisseurs**), puis son onglet **Qualité**.
3. Dans **Évaluer ce fournisseur sur la qualité**, choisissez le type (**Sélection d'un nouveau
   fournisseur** pour un premier choix, **Réévaluation périodique** ensuite, ou **Réévaluation après
   un événement**, par exemple après une livraison ratée) et la date.
4. Notez les **critères qualité** de 1 (insuffisant) à 4 (très bon) : conformité des produits et
   services livrés, respect des délais, réactivité et communication, traitement des réclamations et
   des non-conformités, management de la qualité du fournisseur. Laissez **Non évalué** un critère
   qui ne s'applique pas. Le score est la moyenne des critères notés, sur 100.
5. Choisissez la **décision** : **Fournisseur approuvé**, **Fournisseur approuvé sous conditions**
   ou **Fournisseur non approuvé**. Le score n'est qu'un repère (à partir de 75 approuvé, à partir
   de 50 sous conditions) : c'est vous qui décidez. Hors approbation, indiquez les **conditions** à
   remplir ou le **motif**.
6. La **prochaine réévaluation** est proposée un an plus tard ; changez-la au besoin, puis cliquez sur
   **Enregistrer l'évaluation**. L'historique des évaluations reste dans l'onglet, comme preuve.

La page **Évaluations qualité des fournisseurs** de la rubrique **Qualité (ISO 9001)** liste la
dernière décision de chaque fournisseur, avec un compteur par statut : non approuvé, réévaluation en
retard, réévaluation bientôt due (30 jours), à jour. Cliquez sur un compteur pour filtrer la liste.
Sans ISO 9001 active, ni l'onglet ni la page n'apparaissent ; les évaluations sont gardées.
