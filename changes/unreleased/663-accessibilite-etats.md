### Fixed

- **Boutons survolés ou atteints au clavier** (issue #663) : le texte reste lisible dans tous les thèmes
  de GLPI. Un bouton rouge « contour » tombait à 1,4:1 en thème clair, un bouton gris à 2,4:1 avec
  le thème « darker » ; ils ont maintenant au moins 4,5:1.
- **Textes de couleur** (issue #663) : les libellés rouges, verts ou orange restent lisibles en thème
  clair et sombre sur tous les écrans du plugin, y compris les onglets posés sur une fiche de GLPI (champs
  manquants de l'onglet DORA d'un contrat). Le focus clavier des boutons du plugin a un contour visible.
- **Contrastes des fiches** (issue #663) : titres de section sous GLPI 11, pastille d'entité et champs en
  lecture seule.
- **Lecteurs d'écran** (issue #663) : les courbes de la trajectoire et des revues d'un risque ont une
  description en texte ; les en-têtes de tableau, les icônes et les libellés de champs sont reliés à
  leur contenu sur tous les écrans du plugin ; des boutons et des champs sans nom en ont un.
- **Rôles du SMSI** (issue #663) : un rôle dont le groupe a été supprimé de GLPI est affiché « Sans groupe »,
  sans lien vide.
- **Contrôles de cohérence** (issue #1903) : plus d'avertissement PHP quand PCI DSS n'est pas activé.

### Documentation

- **Accessibilité** (issue #663) : la déclaration précise que la conformité n'est pas établie et ce qui
  n'est pas vérifié. Une fiche décrit les cinq parcours à essayer avec le lecteur d'écran NVDA.
