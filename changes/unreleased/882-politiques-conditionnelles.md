### Added

- **Politiques à blocs conditionnels** (issue #882, mesure A.5.1). Un paragraphe d'une politique
  s'affiche ou se masque selon les référentiels activés (onglet Référentiels de la configuration) ou
  les connecteurs configurés (onglet Connecteurs). Sous la description de la politique, l'auteur
  choisit la condition dans une liste et clique sur **Insérer un bloc conditionnel**, sans connaître
  de syntaxe ; les repères `[[if ...]]` / `[[endif]]` forment une liste fermée, jamais évaluée comme
  du code. Un aperçu liste chaque bloc, affiché ou masqué, avec sa raison (référentiel désactivé,
  connecteur non configuré, condition inconnue, repère mal fermé) et le texte tel que les lecteurs le
  verront. Le texte rendu est celui du PDF soumis à l'approbation et de l'onglet **Mes politiques** ;
  il est figé à l'approbation : si un référentiel ou un connecteur change ensuite, la politique
  approuvée n'est pas modifiée en silence, l'onglet **Approbation** et la fiche signalent « Texte
  rendu changé depuis l'approbation ». Les modèles de politiques fournis en donnent des exemples
  (notification NIS2 et DORA, relevé des sauvegardes Veeam, MFA lue dans Entra ID, plateforme de
  journaux).
