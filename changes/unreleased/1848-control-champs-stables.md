### Documentation

- **Surface d'intégration : applicabilité et mise en œuvre des mesures** (issue #1848). La page
  `docs/INTEGRATION.md` (et sa version anglaise) documente pour `Control` les champs stables
  `applicability` (`yes`, `no`, `partial`) et `implementation_status` (`not_started`,
  `in_progress`, `implemented`, `verified`), la signification de chaque valeur et la règle de
  lecture par la classe et ses droits. Un plugin tiers peut ainsi distinguer une mesure non
  applicable d'une mesure applicable mais non couverte, en lecture seule. Le test de contrat de la
  page vérifie ces champs et ces valeurs.
