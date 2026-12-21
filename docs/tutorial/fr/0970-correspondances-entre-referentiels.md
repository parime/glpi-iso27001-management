### Relier directement deux référentiels par une table de correspondance

Quand vous suivez plusieurs référentiels (NIS2 et le NIST CSF, ISO 9001 et NIS2, un référentiel de
groupe importé ({{step:0580-import-custom-framework}}) et un référentiel intégré), passer par
l'Annexe A de l'ISO 27001 pour les relier fait perdre de la précision. Une table de correspondance
relie directement les exigences des deux référentiels.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre
   **Correspondances entre référentiels**. La liste des référentiels proposés suit les référentiels
   activés et les normes actives ({{step:0870-normes-actives}}).
2. Préparez un fichier CSV avec une paire d'exigences par ligne et les colonnes `source_code`
   (code dans le référentiel source, par exemple `21.2.a` pour NIS2), `target_code` (code dans le
   référentiel cible, par exemple `GV.RM-01` pour le NIST CSF), `relationship` et `comment`
   (facultatives). La relation vaut `equivalent`, `subset` (l'exigence source est couverte par la
   cible), `superset` (elle couvre la cible), `partial`, ou reste vide si la table ne le dit pas.
3. Si vous partez d'une table publiée, téléchargez-la chez son éditeur, par exemple le programme
   OLIR du NIST (https://csrc.nist.gov/projects/olir) ou le guide technique de l'ENISA pour le
   règlement d'exécution (UE) 2024/2690
   (https://www.enisa.europa.eu/publications/nis2-technical-implementation-guidance), et
   vérifiez sa licence. Le plugin n'en livre aucune.
4. Dans **Importer une table de correspondance**, donnez un nom, choisissez le **Référentiel
   source** et le **Référentiel cible**, renseignez la **Source de la table** et sa **Licence**,
   choisissez le fichier puis cliquez sur **Analyser le fichier**. Rien n'est encore enregistré.
5. L'analyse montre les lignes rejetées (exigence inconnue du référentiel, relation inconnue, paire
   en double) et les paires lues. Quand le plugin ne connaît pas la liste des exigences d'un
   référentiel (une norme de système de management par exemple), un avertissement indique que les
   codes sont gardés tels quels. Cliquez sur **Confirmer l'import**.
6. La consultation se fait dans le menu du plugin, **Réglementations > Correspondances entre
   référentiels** (le lien est aussi dans le cadre de la configuration). Dans **Correspondances
   d'une exigence**, choisissez un référentiel, saisissez un code d'exigence et cliquez sur
   **Rechercher** : toutes les tables qui contiennent cette exigence s'affichent, dans les deux
   sens, avec la relation vue depuis l'exigence cherchée. Le code peut être saisi en minuscules.
7. La liste **Tables de correspondance importées** donne le nombre de paires, la source et la
   licence de chaque table ; cliquez sur son nom pour lire ses paires. La suppression se fait dans
   la configuration ; l'import et la suppression sont inscrits au journal d'audit.
