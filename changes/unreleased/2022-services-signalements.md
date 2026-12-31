### Added

- **État des services : retour au vert complété** (issue #2022, mesures A.5.24, A.5.26 et A.5.30). Quand le
  retour automatique est activé, lier un Problème déjà résolu à un service en panne le repasse en
  opérationnel. Le message affiché au retour au vert est préréglé (« Service rétabli ») et se modifie dans
  la configuration du plugin, bloc « État des services » ; vide, aucun message n'est affiché. Chaque
  changement d'état, manuel ou automatique, est inscrit au journal d'audit de sécurité.
- **Dependency-Track : indicateur de risque et carte du tableau de bord** (issue #2022, mesures A.8.28 et
  A.8.30). Nombre de constats critiques ou élevés encore ouverts des applications rattachées à un projet,
  dans les entités visibles.
- **Canal d'alerte anonyme : suivi du récapitulatif quotidien** (issue #2022, mesure A.6.8). Un encadré, dans
  les réglages et sur la liste des signalements, avertit quand la tâche planifiée `whistleblowdigest` n'a pas
  tourné depuis un jour. À l'installation, elle suit le mode de la tâche d'envoi des courriels de GLPI. Les
  sauvegardes du plugin contiennent les signalements et les échanges, sans les données de travail du canal.

### Fixed

- **État des services sous GLPI 11** (issue #2022) : la liste « Services affichés » reprend les services déjà
  choisis, et enregistrer le bloc de réglages les conserve.
