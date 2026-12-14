### Changed

- **Qualité du code : tests des connecteurs EDR, des signaux de vulnérabilité et des sources de
  preuves** (issue #1513). Nouveaux tests d'intégration de l'écran de vérification des alertes ESET
  PROTECT, Sophos Central et SentinelOne (propositions limitées aux entités de la session, lien de
  console non HTTP(S) jamais repris, rien lu ni appelé sans connecteur configuré, secret jamais
  renvoyé à l'écran, adresse interne refusée sans appel réseau) et du catalogue CISA KEV et des
  sources complémentaires de CVE (drapeau KEV qui suit le catalogue, résultats remplacés sans
  doublon, aucun appel quand rien n'est dû). Également couverts : l'inventaire de la surface
  d'attaque externe et les domaines surveillés (entité active seulement, journal d'audit),
  les sources Risques et Incidents de la vue Sécurité 360°, la source SharePoint des preuves
  (bibliothèque non autorisée refusée sans appel) et l'onglet des tests automatiques d'une
  mesure (indicateurs limités aux entités et aux droits). Aucun changement de comportement du
  plugin.
