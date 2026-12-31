### Added

- **Dossier de preuves généré automatiquement** (issue #2013, article 7.5). Dans **Configuration >
  Plugins > GRC Manager**, une planification prépare le dossier chaque semaine, mois, trimestre ou
  année. Le dossier est celui que la personne responsable désignée obtiendrait en cliquant elle-même
  sur le bouton : mêmes documents, mêmes lecteurs. Le nombre de dossiers planifiés conservés se
  règle ; un dossier généré à la main ou rattaché à une fiche n'est jamais supprimé. Un échec
  s'affiche sur la page et prévient la personne responsable. Désactivé par défaut ; demande le
  planificateur du système (mode CLI).
- **Direction destinataire des rapports d'audit interne** (issue #2013, article 9.2). La configuration
  désigne les personnes ou les groupes de la direction : le destinataire de la remise se choisit
  parmi eux, et une notification, désactivée par défaut, les prévient. Livré vide : rien ne change.
- **Date choisie au moment de planifier un audit** depuis le programme (issue #2013) : la date proposée
  peut être changée, dans l'année de la case.
- **Plan d'échantillonnage de l'organisme et mesures bloquées en PDF** (issue #2013), avec le cycle, le
  filtre et le tri affichés.

### Changed

- **Processus d'un constat choisi dans la liste des processus** (issue #2013). Le constat suit le
  processus quand celui-ci change de nom, et deux processus de même nom ne se confondent plus. Les
  constats existants sont reliés à la mise à jour quand un seul processus porte le nom saisi ; ce nom
  n'est jamais modifié.

### Fixed

- **Plan d'audit de l'organisme** (issue #2013) : les constats y suivent les mêmes droits que dans leur
  liste.
- **Programme d'audit** (issue #2013) : la liste des exigences non couvertes passe à la ligne au lieu de
  dépasser de l'écran.
