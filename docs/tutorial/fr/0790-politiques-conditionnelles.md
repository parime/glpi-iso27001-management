### Adapter une politique aux référentiels et connecteurs activés

Un même texte de politique peut contenir des paragraphes qui ne valent que dans certains cas : les
délais de notification NIS2 si le référentiel NIS2 est activé, le relevé automatique des sauvegardes
si le connecteur Veeam est configuré, etc.

1. Ouvrez une politique (**GRC > Politiques et procédures > Politiques de sécurité**), puis sélectionnez dans la **Description** le
   paragraphe concerné.
2. Sous la description, dans **Bloc conditionnel**, choisissez le référentiel ou le connecteur (son
   état actuel est indiqué entre parenthèses) et s'il faut afficher le bloc quand il est activé ou
   quand il ne l'est pas. Cliquez sur **Insérer un bloc conditionnel**, puis enregistrez.
3. Le cadre **Aperçu des blocs conditionnels** liste chaque bloc avec son résultat (affiché, masqué)
   et la raison ; **Texte tel que les lecteurs le verront** montre le texte rendu, celui du PDF soumis
   à l'approbation et de l'onglet **Mes politiques**.

Une fois la politique approuvée, son texte rendu est figé : si un référentiel ou un connecteur change
ensuite, les lecteurs reçoivent toujours le texte approuvé et la politique affiche « Texte rendu
changé depuis l'approbation ». Préparez alors une nouvelle version pour la faire approuver. Les
modèles de politiques (**GRC > Politiques et procédures > Modèles de politiques**) indiquent leurs paragraphes
conditionnels sur chaque carte.
