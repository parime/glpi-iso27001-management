### Fixed

- **Modèles d'incident de sécurité : type des références dans les tables GLPI** (issue #1512,
  contribution de kenllyacosta). Les colonnes `plugingrcmanagersecurityincidenttemplates_id` des
  entités, des catégories ITIL et des profils sont créées en clé étrangère non signée, comme les
  identifiants des modèles. Une installation existante est convertie une seule fois : une colonne
  déjà correcte n'est plus modifiée à chaque mise à jour, et la mise à jour s'arrête avec un message
  explicite si une valeur négative est trouvée, au lieu de la tronquer.
