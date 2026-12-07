### Added

- **Estimation financière des risques** (issue #541, exigences 6.1.2 et 6.1.3). Facultative et
  désactivée par défaut : Configuration > Plugins > GRC Manager, onglet **Risques**, cadre
  **Estimation financière des risques** (activation et devise, EUR par défaut ; les montants suivent
  le format des nombres de GLPI). Une fois activée, la fiche de chaque risque a un onglet
  **Estimation financière** : fréquence annuelle des événements de perte et perte par événement
  (minimum, probable, maximum), avant et après traitement. Le plugin calcule la perte annuelle
  estimée avant et après traitement (perte par événement en moyenne PERT, (minimum + 4 x probable +
  maximum) / 6, multipliée par la fréquence, découpage de la méthode FAIR) et la perte évitée par
  le traitement. L'onglet la compare, sans les mélanger, à la perte annuelle attendue d'après
  l'historique des pertes (#1183) et au niveau d'impact financier du BIA des processus menacés. Pour
  chaque action du plan de traitement : coût et part de la réduction qu'elle apporte, perte évitée
  par an, retour sur investissement (ROSI de l'ENISA) et délai de rentabilisation, puis le total du
  plan. Colonnes **Perte annuelle estimée avant traitement** et **après traitement** du registre
  des risques (triables et filtrables), cartes **Exposition annuelle estimée par catégorie de
  risque** (avant et après traitement) du tableau de bord, et page **Exposition financière annuelle
  estimée par catégorie de risque** dans le PDF du registre. La cotation qualitative (probabilité x
  impact) ne change pas.
