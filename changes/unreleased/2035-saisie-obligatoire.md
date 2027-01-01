### Changed

- **Contrôles de cohérence** (issue #2035) : une règle « Fiches sans titre » liste les fiches enregistrées sans titre
  avant cette version. Elles restent modifiables.
- **Contrôles automatiques plus rapides** (intégration continue, sans effet sur le plugin installé) : les vérifications
  dans un vrai GLPI 11 et 12 (matrice d'accès, XSS, erreurs JavaScript, accessibilité, anciennes adresses, purge)
  tournent dans des jobs parallèles au lieu d'un seul job d'une heure par version. Les mêmes contrôles sont exécutés.

### Fixed

- **Fiches sans titre** (issue #2035) : une fiche ne s'enregistre plus sans son titre (ou son nom, son sujet, sa
  description pour une action), depuis un formulaire, une action en masse, un import ou l'API, et une modification ne
  peut plus l'effacer. Les tâches planifiées et les connecteurs continuent de créer leurs fiches, avec un titre
  provisoire si la source n'en donne pas.
- **Formulaire refusé par le serveur** (issue #2035) : la saisie revient dans le formulaire et le message est écrit
  sous le champ à corriger, ou au-dessus du formulaire quand il ne désigne pas un champ. Les fichiers joints sont à
  choisir de nouveau.
- **Infobulles au clavier** (issue #2035) : l'explication suit son élément quand la page défile, au lieu de se fermer.
- **Listes d'utilisateurs** (issue #2035) : dans 16 formulaires (évaluation d'une application, demandes de preuves,
  liste de contrôle d'audit, campagne de maturité...), le libellé d'une liste d'utilisateurs désigne maintenant bien
  sa liste, y compris quand la page en a plusieurs.
- **Exigences ISO/IEC 27035, vulnérabilités d'un poste, nomenclatures d'un fournisseur** (issue #2035) : liens
  soulignés et assez espacés pour être visés, ordre des titres respecté.
