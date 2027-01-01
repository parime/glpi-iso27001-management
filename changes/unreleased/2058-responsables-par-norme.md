### Added

- **Un responsable et une adresse générique par norme** (issue #2058). Le bloc des rôles (configuration du plugin,
  onglet Personnes et politiques) propose pour chaque norme active un groupe GLPI et une adresse générique ; un champ
  vide garde le responsable commun. Une entité peut avoir un autre responsable, repris par ses sous-entités.
- Les groupes des responsables se créent depuis ce bloc, un par un ou en une fois après avoir vu la liste. Rien n'est
  créé sans demande, un groupe du même nom est repris, et un groupe sans membre actif est signalé. Avec une version compatible de
  Configuration GLPI Auto, c'est son assistant qui les crée. La liste de démarrage garde l'étape tant qu'un groupe
  manque.
- Les notifications qui concernent une norme proposent deux destinataires : « Responsable de la norme (groupe) » et
  « Adresse générique de la norme ». Aucun n'est ajouté d'office. Une adresse générique ne reçoit qu'un message court
  avec un lien, quel que soit le modèle choisi ; un essai est possible depuis le réglage.
- Le responsable est affiché dans la rubrique de sa norme, dans la matrice des responsabilités et dans son PDF.
- **Autres normes disponibles** (issue #2057) : le tableau de bord et la page des référentiels nomment les normes
  inactives et mènent au réglage, ou invitent à demander à l'administrateur. La ligne se masque.
- **Entrée « Sûreté de la chaîne logistique (TAPA) »** dans le menu GRC quand la norme est active (issue #2057) : les
  sites suivis, leur niveau, leur certificat et leur prochaine échéance.

### Changed

- Le menu suit les normes actives et les droits dès la page suivante, pour tout le monde, sans se reconnecter
  (issue #2057).
