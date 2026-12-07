### Chiffrer l'exposition financière des risques (exigences 6.1.2 et 6.1.3)

La matrice probabilité x impact ne dit pas combien un risque peut coûter. L'estimation financière,
facultative, traduit un risque en perte annuelle estimée, avant et après traitement, et compare le
coût des actions de traitement à la perte qu'elles évitent. Elle ne change pas la cotation du
risque.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Estimation financière des
   risques**, cochez **Activer l'estimation financière des risques** et vérifiez la devise (code à
   trois lettres, EUR par défaut). Les montants s'affichent au format des nombres de GLPI.
2. Ouvrez un risque, onglet **Estimation financière**. Dans la colonne **Avant traitement**,
   indiquez combien de fois par an l'événement redouté peut survenir (0,5 = une fois tous les deux
   ans) et ce qu'il coûterait à chaque fois : perte minimale, probable et maximale. Seules la
   fréquence et la perte probable sont obligatoires.
3. Dans la colonne **Après traitement**, indiquez ce qui change une fois le plan de traitement
   réalisé (souvent la fréquence) ; une case vide reprend la valeur d'avant traitement. Enregistrez.
4. Le cadre du haut donne la **perte annuelle estimée** avant et après traitement et la **perte
   évitée**. Le cadre **Repères** rappelle, à part, la perte annuelle attendue d'après les
   événements de perte réellement enregistrés (étape {{step:0700-evenements-de-perte}}) et l'impact
   financier noté dans le BIA des processus menacés : si les pertes réelles dépassent l'estimation
   après traitement, revoyez l'estimation.
5. Sous **Retour sur investissement des actions de traitement**, donnez le coût de chaque action
   sur sa première année et la part de la réduction qu'elle apporte (les parts d'un risque font
   100 % au plus). Le plugin affiche la perte évitée par an, le retour sur investissement et le
   délai de rentabilisation de chaque action, puis du plan entier.
6. **Comment est-ce calculé ?**, en bas de l'onglet : perte par événement = (minimum + 4 x probable
   + maximum) / 6 (estimation PERT à trois points), perte annuelle = fréquence x perte par
   événement (découpage de la méthode FAIR), retour sur investissement = (perte évitée - coût) /
   coût (ROSI de l'ENISA).
7. Le registre des risques a deux colonnes triables, **Perte annuelle estimée avant traitement** et
   **après traitement**. Les cartes **Exposition annuelle estimée par catégorie de risque** (avant
   et après traitement) du tableau de bord et la dernière page du registre des risques en PDF font
   le total par catégorie des risques non clos.
