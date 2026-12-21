### Fixed

- **GLPI 12 : plus d'avertissement de dépréciation du jeton CSRF dans les formulaires** (issue
  #1674, suite de #1668). Tous les gabarits du plugin obtiennent leur jeton par
  `Compat\Csrf::token()` au lieu de la fonction Twig `csrf_token()` de GLPI : le jeton reste envoyé
  et vérifié sous GLPI 11, et GLPI 12 n'appelle plus `Session::getNewCSRFToken()`, déprécié. Un test
  empêche de réintroduire `csrf_token()` dans les gabarits.
