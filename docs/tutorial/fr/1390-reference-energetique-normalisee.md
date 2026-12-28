### Comparer l'énergie à conditions égales (référence normalisée)

Un hiver doux ou une baisse d'activité fait baisser la consommation sans aucun progrès. La référence
normalisée calcule la consommation attendue d'après ce qui la fait varier, puis la compare à la
consommation mesurée. Elle s'ajoute à la référence simple de l'indicateur, sans la remplacer.

1. Préparez l'indicateur ({{step:1040-energie-iso50001}}) : choisissez l'**usage énergétique** suivi et
   donnez la **période de référence**, par exemple du 1er janvier au 31 décembre. Les relevés de l'usage
   ({{step:1041-releves-energie}}) doivent être dans la même entité que l'indicateur et couvrir des mois
   entiers : un relevé à cheval sur deux mois n'est pas réparti, découpez-le.
2. Ouvrez l'onglet **Référence normalisée** de la fiche et ajoutez une à trois variables : degrés-jours de
   chauffage, pièces produites, jours d'occupation. Le plugin ne se connecte à aucun service météo.
3. Saisissez les valeurs mois par mois, ou importez un fichier CSV : une colonne « mois » (AAAA-MM ou
   MM/AAAA) et une colonne par variable, qui porte son nom. Laissez **Simulation** cochée pour vérifier,
   puis décochez-la.
4. L'encadré **Références calculées** montre chaque combinaison de variables : l'équation, le R² (la part
   des variations de consommation que les variables expliquent), le nombre de mois et l'effet de chaque
   variable. **Fiable**, **Fragile** ou **Calcul impossible** est toujours accompagné de la raison, par
   exemple trop peu de mois ou deux variables qui disent la même chose.
5. Choisissez l'équation qui a du sens pour votre site, puis **Valider et figer cette référence**. Un
   résultat fragile demande d'écrire pourquoi vous l'acceptez. La version validée ne change plus ; une
   nouvelle validation crée la version suivante, et les anciennes restent consultables avec leurs données.
6. Les mois suivants apparaissent dans la courbe et dans le tableau par année : amélioration = consommation
   attendue moins consommation mesurée. Un mois plus froid que tous ceux de la période de référence, ou
   sans relevé complet, n'est pas compté, et la raison est affichée.
7. Après un changement important (nouveau bâtiment, nouvelle machine), **Signaler un changement majeur du
   site** : la référence est marquée à revoir.

Le R² minimal se règle dans la configuration du plugin, onglet **Mesures, audits et preuves**. Les seuils
par défaut viennent du [protocole public de mesure du programme Superior Energy
Performance](https://www.energy.gov/sites/prod/files/2014/05/f15/SEP_MV_Protocol.pdf) (département de
l'Énergie des États-Unis), pas du texte d'ISO 50001 ni d'ISO 50006.
