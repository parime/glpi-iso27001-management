### Security

- **Alertes de sécurité SonarQube Cloud traitées** (issue #1498). Les identifiants des formulaires
  et le nom temporaire d'une copie de quiz déposée sont tirés d'un générateur cryptographique
  (`random_int()` de PHP, `Toolbox::getRandomString()` du cœur de GLPI pour le fichier) au lieu de
  `mt_rand()` et `uniqid()` : le nom du fichier temporaire n'est plus prévisible. Les scripts
  Python de la CI (génération du wiki, catalogue de la marketplace) n'acceptent plus de chemin
  sortant du dépôt ou du dossier de sortie. Les empreintes sha1 restantes sont des clés de
  rapprochement déjà enregistrées (aucune valeur de sécurité), les URL `http://` des espaces de
  noms OSCAL et les plages d'adresses privées sont des identifiants normalisés, jamais contactés :
  chacune porte sa justification dans le code.
