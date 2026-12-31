### Voir le coût cloud d'un fournisseur et d'un processus métier

Avec le plugin **FinOps** actif sur le même GLPI, GRC Manager montre ce que coûtent vos hébergeurs. Cela aide à
évaluer la dépendance à un fournisseur (mesures A.5.19, A.5.22 et A.5.23) et à classer les priorités de
continuité. Il faut une version de FinOps qui fournit son API de lecture des coûts, et le droit de lecture de
FinOps dans votre profil.

1. Dans **Gestion > FinOps > Coûts > Dépendance aux fournisseurs**, reliez chaque fournisseur cloud à son
   fournisseur GLPI, par exemple « cloud-demo » à « Hébergeur Exemple (fictif) ».
2. Dans FinOps, page **Ressources**, rattachez les ressources facturées à vos ordinateurs, applications ou
   matériels réseau.
3. Ouvrez la fiche du fournisseur, onglet **Sécurité** : le cadre **Coûts cloud (FinOps)** donne le coût des
   12 derniers mois terminés et sa part dans la dépense importée.
4. Ouvrez un processus métier, onglet **Dépendances** : le même cadre, sous le tableau, donne le coût des éléments
   liés par fournisseur cloud, puis avec les dépendances indirectes.
5. **Ouvrir dans FinOps** mène au détail.

Exemple fictif : le processus « Facturation » dépend de deux serveurs, qui coûtent 1 200 EUR et 300 EUR. Le cadre
affiche 1 500 EUR.

À savoir :

- chaque monnaie a son montant : rien n'est converti ni additionné ;
- un élément partagé compte en entier dans chaque processus : n'additionnez pas les processus ;
- si des mois n'ont aucun coût importé, le cadre dit combien de mois en ont un ;
- le cadre n'apparaît pas sans coût, sans FinOps ou sans le droit de le lire. Les montants ne sont pas copiés dans
  GRC Manager, et la criticité n'est jamais modifiée.
