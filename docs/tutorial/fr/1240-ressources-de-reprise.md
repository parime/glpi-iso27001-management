### Dire de quoi un processus a besoin pour redémarrer

La BIA dit en combien de temps un processus doit reprendre. L'onglet **Ressources de reprise** dit à quel
niveau, et avec quoi. Il sert de preuve pour la mesure A.5.30 et pour ISO 22301 (8.2.2 et 8.3).

1. Ouvrez **Assistance > Crise et continuité > Processus métier**, puis un processus, onglet
   **Ressources de reprise**.
2. Pour chaque palier, indiquez la part d'activité à rétablir, ce qui doit fonctionner, l'effectif et les
   postes de travail minimaux. Exemple pour la paie : 30 % après 24 heures, « virements des salaires »,
   3 personnes. Laissez vide ce qui n'est pas défini ; 0 veut dire « rien d'attendu à ce palier ».
3. Ajoutez les **personnes** et **équipes clés**, les **sites de repli** et les **documents vitaux**, avec
   le palier à partir duquel chacun est nécessaire. Pour un site, saisissez sa capacité : elle est commune
   à tous les processus qui s'y replient.
4. Dans **Éléments et fournisseurs indispensables**, choisissez parmi les dépendances déjà liées au
   processus. Si un élément manque, ajoutez-le d'abord dans l'onglet **Dépendances**.
5. Lisez les alertes : niveau attendu après la durée maximale d'interruption, personne clé unique de
   plusieurs processus critiques, site trop petit, fournisseur sans évaluation ou sans plan de continuité.
   Rien n'est corrigé à votre place.

Ces besoins sont repris dans le **plan de continuité en PDF** et dans la **cellule de crise**, rubrique
**Ressources à mobiliser**. Un plan déjà soumis à l'approbation garde le contenu figé ce jour-là.

Les paliers (4 heures, 1 jour, 3 jours et 1 semaine au départ) se règlent dans **Configuration > Plugins >
GRC Manager**, onglet **Risques et incidents**. Il faut le droit de la continuité ; un processus que vous ne
pouvez pas voir est compté, jamais nommé.
