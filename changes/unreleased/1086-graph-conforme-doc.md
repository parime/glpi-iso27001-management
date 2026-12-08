### Fixed

- **Connecteur Microsoft Graph conforme à la documentation officielle** (issue #1086, mesures A.5.15
  et A.8.5). Les sites SharePoint sont listés par `GET /sites/getAllSites` (la recherche
  `sites?search=*` n'est pas documentée), les sites personnels écartés par `isPersonalSite`. Les
  droits hérités d'une bibliothèque ne sont plus comptés deux fois : SharePoint et OneDrive
  Entreprise ne renvoient pas `inheritedFrom`, ils sont reconnus en les comparant aux droits de la
  racine. Une identité Graph n'ayant pas d'adresse électronique, l'adresse et le type invité d'un
  compte sont lus dans l'annuaire par son identifiant. Propriétaires et membres d'équipe lus en
  requête avancée, comme l'exige la documentation. Permission `Organization.Read.All` ajoutée à la
  liste. Sans licence Microsoft Entra ID P1 ou P2, la lecture du rapport MFA affiche un message
  clair et propose l'import CSV, au lieu d'un refus d'accès générique.

### Changed

- **Prérequis du connecteur Microsoft Graph visibles** (issue #1086). Dans Configuration > Plugins
  > GRC Manager > Connecteurs, le bloc Microsoft Entra ID liste chaque prérequis (à quoi il sert,
  permission à accorder, licence) ; « Tester la connexion » vérifie chacun et affiche son état :
  accordée, permission absente, licence absente.
