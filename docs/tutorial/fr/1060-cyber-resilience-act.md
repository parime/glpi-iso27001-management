### Évaluer ses produits au regard du Cyber Resilience Act

Le Cyber Resilience Act (règlement (UE) 2024/2847) s'applique aux fabricants de produits comportant
des éléments numériques : logiciels, objets connectés, applications vendues dans l'Union européenne.
Le signalement des vulnérabilités activement exploitées et des incidents graves s'applique depuis le
11 septembre 2026 ; toutes les autres obligations, dont les exigences essentielles de l'Annexe I,
s'appliquent à partir du 11 décembre 2027.

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Réglementations
   européennes**, cochez **Cyber Resilience Act (UE 2024/2847)**, puis cliquez sur **Enregistrer**.
2. Ouvrez la page **Référentiels** : la carte du Cyber Resilience Act affiche les échéances (avec
   le nombre de jours restants) et les 22 exigences de l'Annexe I, avec les mesures de l'Annexe A
   d'ISO 27001 reliées. Cliquez sur **Évaluer les produits**.
3. Dans **Réglementations > Produits CRA**, cliquez sur **Ajouter un produit**. Donnez son nom et sa
   version, liez-le à son **application** de GLPI (celle où vous importez son SBOM et ses
   déclarations VEX, voir {{step:0472-sbom-and-vex-of-your-products}}), indiquez la fin de sa
   période de support, l'adresse de signalement des vulnérabilités et l'adresse de la politique de
   divulgation coordonnée. Vous pouvez aussi partir de l'onglet **Cyber Resilience Act** de
   l'application ou du logiciel.
4. Dans l'onglet **Documents** du produit, joignez vos preuves : analyse de risque, rapports de
   tests de sécurité, politique de divulgation, avis de sécurité publiés.
5. Dans l'onglet **Évaluation de l'Annexe I**, choisissez pour chaque exigence son statut et la
   preuve parmi les documents du produit, puis cliquez sur **Enregistrer l'évaluation**. Une
   exigence des points 2 a) à m) de la partie I peut être **non applicable** si l'analyse de risque
   du produit le montre : la justification est alors obligatoire. Les exigences de la partie II
   affichent ce que GRC sait déjà : SBOM importés, déclarations VEX encore « affecté », adresse de
   signalement et période de support.
6. Le taux de conformité de chaque produit apparaît dans le registre et l'onglet ; le taux global
   apparaît dans **Réglementations > Évaluations > Évaluation par référentiel**.

Les exigences sont résumées par ce projet ; seul le texte publié au Journal officiel de l'Union
européenne fait foi. La correspondance avec l'Annexe A est indicative.
