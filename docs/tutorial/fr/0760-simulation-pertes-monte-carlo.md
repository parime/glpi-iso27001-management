### Simuler les pertes annuelles (méthode de Monte-Carlo, exigences 6.1.2 et 6.1.3)

La perte annuelle attendue est une moyenne : elle ne dit pas ce que coûterait une mauvaise année. La
simulation tire au sort des milliers d'années possibles à partir de l'estimation financière des
risques (étape {{step:0730-estimation-financiere-risques}}) ou, à défaut, de leurs pertes réelles des
trois dernières années (étape {{step:0700-evenements-de-perte}}).

1. Facultatif : dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Simulation de
   Monte-Carlo des pertes**, réglez le nombre d'**années simulées** (10 000 par défaut) et la
   **graine des tirages aléatoires**. Une même graine redonne les mêmes chiffres pour les mêmes
   données.
2. Ouvrez GRC & Conformité > **Analyses de risques** > **Pertes financières** > **Simulation des pertes**. Le cadre **Comment fonctionne
   la simulation ?** résume la méthode en langage simple.
3. Cliquez sur **Lancer la simulation** (il faut pouvoir modifier le registre des risques). Le calcul
   prend quelques secondes ; son résultat est gardé et la page l'affiche ensuite sans recalculer. Un
   bandeau signale quand des risques ou des pertes ont changé depuis : relancez-la.
4. Le cadre **Tous les risques simulés** donne, avant et après traitement, l'année moyenne, une année
   sur deux (P50), une mauvaise année (P90, une sur dix), une très mauvaise (P95) et une année extrême
   (P99), ainsi que la réduction apportée par les plans de traitement.
5. La **courbe de dépassement de perte** se lit ainsi : un point (X, Y) signifie que la perte de
   l'année dépasse X avec une probabilité de Y %. La liste au-dessus affiche la courbe d'un seul
   risque.
6. Le tableau **Par risque** donne l'origine des données de chaque risque (estimation financière ou
   historique des pertes), sa fréquence, et ses pertes avant et après traitement. Un risque sans
   valeurs après traitement garde sa perte : complétez la colonne **Après traitement** de son
   estimation financière.
