### Added

- **Couverture MFA : lecture planifiée et connecteurs Okta et Google Workspace** (issue #917, suite
  de #852, mesures A.8.5 et A.5.17). Une action automatique « mfasync », désactivée par défaut,
  relit chaque jour le rapport des inscriptions MFA d'Entra ID par Microsoft Graph, et désormais
  aussi Okta (facteurs actifs de chaque utilisateur, jeton d'API) et Google Workspace (inscription
  à la validation en deux étapes, compte de service avec délégation au niveau du domaine). Chaque
  fournisseur se règle et s'active dans Configuration > Plugins > GRC Manager, onglet Connecteurs,
  avec l'entité où ranger le résultat ; la page Couverture MFA propose « Lire maintenant » pour
  Okta et Google Workspace. Lecture seule, secrets chiffrés et jamais réaffichés, attente
  respectée quand le fournisseur demande de ralentir ; une lecture en erreur ou incomplète ne
  remplace rien. L'import CSV reste disponible. L'encadré « À quoi sert cette page ? » présente la
  lecture directe.

### Fixed

- **Couverture MFA** (issue #917) : le bloc Microsoft Graph de l'onglet Connecteurs affiche de
  nouveau la date de la dernière lecture.
