### Added

- **Déclaration d'accessibilité** (issue #663), en français et en anglais :
  `docs/ACCESSIBILITY.md` et `docs/ACCESSIBILITY.en.md`. Elle indique le niveau évalué
  (partiellement conforme au niveau AA du RGAA 4.1 et des WCAG 2.2, sur la base de tests
  automatisés), les défauts connus du plugin et du cœur de GLPI, ce qui n'a pas été vérifié
  (lecteur d'écran) et la méthode.

### Fixed

- **Accessibilité** (issue #663) : les colonnes d'action et de libellé sans en-tête ont un en-tête
  nommé, lu par les lecteurs d'écran (17 tableaux). Dans « Mon espace », « Mes responsabilités »
  passe en titre de niveau 3 sous le titre de la carte. Le cliquet d'accessibilité ne tolère plus
  de défaut sur les référentiels personnalisés, « Mon espace » et le formulaire d'exercice de
  droits ; les notifications « toast » de GLPI sont exclues du contrôle, comme les autres
  éléments du cœur.
