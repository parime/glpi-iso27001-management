### Justifier vos fréquences PCI DSS par une analyse de risque ciblée

PCI DSS v4.0.1 laisse choisir la fréquence de certains contrôles (revue des journaux, inspection des
terminaux, changement des mots de passe applicatifs...), à condition qu'une analyse de risque écrite la
justifie (exigence 12.3.1). Une analyse est aussi attendue pour chaque exigence satisfaite par
l'approche personnalisée (exigence 12.3.2).

1. Dans la configuration du plugin, onglet **Référentiels**, cochez **PCI DSS**, puis enregistrez. Tant
   que ce référentiel est décoché, la page des analyses n'existe pas.
2. Ouvrez **Réglementations > Analyses de risque ciblées (PCI DSS)**, sous **Filières et produits**. Le
   premier tableau liste les neuf exigences concernées, avec l'état de leur analyse et le taux de
   couverture.
3. Sur la ligne d'une exigence, cliquez sur **Écrire l'analyse**. Remplissez les actifs protégés, les
   menaces, ce qui rend la menace plus ou moins probable et l'impact plus ou moins fort, puis la
   fréquence retenue et sa justification. Vous pouvez relier un risque de votre registre.
4. Si l'exigence ne vous concerne pas (vous n'avez aucun terminal de paiement, par exemple), cliquez sur
   **Aucune analyse nécessaire** et écrivez pourquoi.
5. Pour une exigence satisfaite par une mesure à vous, cliquez sur **Ajouter une exigence** dans le second
   tableau. Décrivez la mesure et ses tests, désignez un approbateur de la direction, et joignez la matrice
   des contrôles et les résultats des tests dans l'onglet **Documents**.
6. L'approbateur trouve l'analyse dans **Mon espace GRC** et clique sur **Approuver l'analyse** en bas de la
   fiche. Si l'analyse change ensuite, elle passe à « Modifiée depuis son approbation » et l'approbation
   est redemandée.
7. La prochaine revue est fixée douze mois après l'analyse au plus tard. Le responsable est prévenu dans
   **Mon espace GRC** ; après sa revue, il met à jour la date de l'analyse. Pour recevoir aussi un ticket
   chaque année, activez la revue **Revue des analyses de risque ciblées de PCI DSS** dans les revues
   périodiques.
8. Cliquez sur **PDF pour l'évaluateur** pour remettre toutes les analyses que vous voyez, ou une seule
   depuis sa fiche.

Les contrôles de cohérence signalent les exigences sans analyse à jour. Les descriptions sont rédigées par
ce projet : seul le standard publié par le PCI SSC fait foi.
