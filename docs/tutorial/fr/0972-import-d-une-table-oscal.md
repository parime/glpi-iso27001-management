### Importer une table de correspondance publiée au format OSCAL

Certains éditeurs publient leurs tables de correspondance au format OSCAL Control Mapping du NIST
(objet `mapping-collection`) plutôt qu'en tableur. Le même cadre que pour le CSV
({{step:0970-correspondances-entre-referentiels}}) les importe sans conversion.

1. Téléchargez la table chez son éditeur, au format JSON, XML ou YAML, et vérifiez sa licence. Le
   fichier ne doit pas dépasser 2 Mo. La description du format est publiée par le NIST :
   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/
2. Si l'un des deux référentiels est un catalogue OSCAL, importez-le d'abord comme référentiel
   personnalisé ({{step:0580-import-custom-framework}}) : ses mesures gardent leur identifiant OSCAL,
   ce qui permet de reconnaître `ac-2.1` pour la mesure `AC-02(01)`.
3. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre
   **Correspondances entre référentiels**. Donnez un nom à la table, choisissez le **Référentiel
   source** et le **Référentiel cible** : les adresses des catalogues écrites dans le fichier ne sont
   jamais ouvertes, c'est vous qui dites à quels référentiels du plugin elles correspondent.
4. Choisissez le fichier dans **Fichier CSV ou OSCAL** et cliquez sur **Analyser le fichier**. Si la
   **Source de la table** est vide, le titre du document OSCAL est repris.
5. Le fichier est contrôlé avec le schéma officiel OSCAL 1.2.3 : un fichier non conforme est refusé
   en entier, avec la raison. Un fichier XML qui déclare un DOCTYPE ou des entités est refusé.
6. L'analyse liste les entrées rejetées, repérées par leur numéro (**Entrée OSCAL**) : relation
   `no-relationship`, partie du texte d'une mesure (`statement`) au lieu d'une mesure entière,
   relation inconnue ou d'un autre vocabulaire, exigence inconnue du référentiel. Les relations
   `equal-to` et `equivalent-to` deviennent « équivalente », `subset-of` « couverte par l'autre »,
   `superset-of` « couvre l'autre » et `intersects-with` « recouvrement partiel ».
7. Cliquez sur **Confirmer l'import**. La table se consulte ensuite dans **Réglementations >
   Correspondances entre référentiels**, comme une table importée en CSV.
