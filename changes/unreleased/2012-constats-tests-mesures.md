### Added

- **Suites données aux constats de tests d'intrusion et de scanners** (issue #2012, mesures A.8.8 et A.8.29).
  Un constat peut être classé « risque accepté » ou « faux positif », avec un motif obligatoire, son auteur
  et sa date. Accepter le risque crée une dérogation à faire approuver par une autre personne, avec une date
  de révision : à l'échéance, le constat est de nouveau à traiter. Un risque accepté reste compté parmi les
  constats ouverts ; un faux positif en sort et est compté à part. Une non-conformité s'ouvre en un clic,
  une seule par constat, avec un lien dans les deux sens. Tous les contre-tests d'un constat sont conservés ;
  ceux déjà enregistrés sont repris.
- **Historique des tests automatiques d'une mesure utilisable comme preuve** (issue #2012). Un clic ajoute un
  PDF des douze derniers mois aux documents de la mesure, donc au dossier de preuves. Un test d'efficacité
  est proposé d'après cet historique et n'est enregistré qu'après votre clic. Nouvelle notification
  « Test automatique d'une mesure revenu au vert », livrée désactivée.

### Changed

- **Risque résiduel proposé** (issue #2012) : les tests automatiques d'une mesure peuvent limiter son effet,
  avec l'explication à l'écran. Un risque déjà évalué ne change jamais seul.

### Fixed

- Page des rapports de scanners et onglet « Tests automatiques » : le nom d'un ordinateur et le lien d'une
  non-conformité ne sont donnés qu'aux personnes qui peuvent les lire (issue #2012).
