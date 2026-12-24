### Added

- **Import des bibliothèques CISO Assistant** (issue #1811). Dans **Configuration > Référentiels >
  Créer ou importer un référentiel personnalisé**, un fichier de bibliothèque CISO Assistant (YAML,
  format v2, jusqu'à 5 Mo) fourni par l'utilisateur devient un référentiel personnalisé : chaque
  nœud évaluable donne une exigence (référence, intitulé, description et annotation), rangée sous
  la section la plus proche, dans la langue de l'utilisateur quand la bibliothèque la traduit.
  L'aperçu affiche la licence et le copyright de la bibliothèque, son éditeur, et compte ce qui
  n'est pas importé (matrices de risque, menaces, mesures de référence, groupes de mise en œuvre,
  questions, échelles de score). La licence reste affichée sur la fiche du référentiel importé. En
  option, la table de correspondance de la même bibliothèque vers ISO/IEC 27001:2022 relie les
  exigences aux mesures de l'Annexe A (taux de conformité). Le plugin ne télécharge et n'embarque
  aucune bibliothèque : l'écran rappelle que l'utilisateur doit avoir le droit d'utiliser le contenu
  (certaines reprennent des normes protégées).
- **Tables de correspondance CISO Assistant** (issue #1811) : le cadre **Correspondances entre
  référentiels** accepte aussi un fichier de correspondance CISO Assistant entre deux référentiels
  du plugin. Les exigences sont reconnues par leur urn (référentiel importé de CISO Assistant) ou par
  la fin de leur urn (« a.5.1 » pour A.5.1) ; la table du fichier qui correspond le mieux aux deux
  référentiels choisis est retenue, au besoin dans l'autre sens. Relations equal, subset, superset et
  intersect reprises, « not_related » refusée ; le copyright du fichier sert de licence si le champ
  est vide.

### Security

- **Lecture sûre du YAML des bibliothèques** (issue #1811) : symfony/yaml sans objets PHP, balises
  personnalisées, constantes ni énumérations (refusées), taille du fichier bornée à 5 Mo, profondeur
  et nombre de valeurs bornés (alias YAML imbriqués refusés), nombre de nœuds et d'exigences bornés ;
  aucune adresse du fichier n'est ouverte, tous les textes sont échappés à l'affichage.
