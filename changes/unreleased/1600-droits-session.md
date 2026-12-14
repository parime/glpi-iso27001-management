### Changed

- **Droits du plugin appliqués sans reconnexion** (issue #1600, suite de #1481). Les droits du
  plugin du profil actif sont relus en base au plus tard cinq minutes après leur modification, et
  tout de suite pour un droit créé par une mise à jour : un droit ajouté ou retiré par
  l'administrateur s'applique sans que la personne ait à se reconnecter. Seule la valeur réglée
  pour le profil est reprise ; les droits de GLPI et des autres plugins ne sont pas touchés.
- **Tableau de bord sans le droit de GLPI « Tous les tableaux de bord »** : au lieu de « tableau de
  bord indisponible », la page explique que le profil ne peut pas lire les tableaux de bord de GLPI
  et où un administrateur règle ce droit.
