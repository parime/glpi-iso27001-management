### Added

- **Couverture des sauvegardes : import planifié depuis un dossier surveillé** (issue #1452). Un
  dossier sous le dossier des fichiers de GLPI (onglet Connecteurs de la configuration ; droit de
  modifier la rubrique Sécurité du parc et la configuration de GLPI) reçoit les exports CSV d'un outil de sauvegarde ;
  l'action automatique `backupcoverageimport`, désactivée par défaut, les importe toutes les heures
  comme l'import manuel, puis range chaque fichier dans `imported` ou `rejected`. L'entité et l'outil
  des lignes importées sont fixés par l'administrateur, jamais par le fichier, et l'import ne dépend
  pas de l'entité de la session. La provenance est gardée et affichée sur la page et dans la preuve
  des mesures A.8.13 et A.5.30 : origine « dossier surveillé », nom du fichier et date. Bouton
  « Importer le dossier maintenant » sur la page (droit de modifier la rubrique Sécurité du parc). Rien n'est écrit dans
  le plugin par un autre outil : le plugin lit le dossier.
- **Colonne facultative `computers_id`** dans les exports de sauvegarde (issue #1452) : l'identifiant
  de l'ordinateur dans GLPI passe avant le nom et l'adresse IP. Il est vérifié à l'import et ignoré
  si l'ordinateur n'existe pas, est à la corbeille, est un gabarit ou n'est pas dans l'entité de
  l'import ou ses sous-entités. Un fichier qui n'a que cette colonne (sans nom ni adresse) est
  accepté.
