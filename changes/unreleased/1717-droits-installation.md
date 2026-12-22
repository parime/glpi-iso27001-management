### Fixed

- **Droits du plugin à l'installation** (issue #1717, règle de glpi-plugin-template) : les droits
  étaient accordés, à l'installation et à chaque mise à jour, au profil trouvé par son nom
  « Super-Admin ». Un profil renommé ne recevait rien, et un Super-Admin volontairement restreint
  retrouvait tous ses droits à la mise à jour suivante. Désormais, chaque droit est accordé à sa
  création seulement, au profil d'id 4 (le Super-Admin livré par GLPI, même renommé) et au profil
  actif de la personne qui installe ; la session est mise à jour, le menu apparaît sans se
  reconnecter. Une mise à jour ne réécrit plus aucun droit déjà présent, et n'en retire aucun. La
  liste de démarrage reconnaît aussi le Super-Admin à son id.
