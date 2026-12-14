### Changed

- **CI : gettext installé malgré un dépôt tiers du runner en échec.** Sur Ubuntu 26.04, le dépôt
  packages.microsoft.com des runners GitHub répond 403 et faisait échouer `apt-get update`, donc les
  tests d'intégration et la compilation des traductions. Contrôles communs passés à v1.15.1.
