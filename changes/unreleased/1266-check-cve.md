### Added

- **Vulnérabilités du parc : « Vérifier une CVE »** (issue #1266, étape 3, mesure A.8.8). Nouvelle
  carte sur la page des vulnérabilités du parc : jusqu'à 5 identifiants CVE saisis, et pour chacun
  le score CVSS, l'EPSS, le badge KEV, la description et les liens de correctif, puis les logiciels
  du parc touchés (versions, machines) avec leur ticket ouvert. La fiche NVD manquante est lue à la
  demande si l'enrichissement NVD est activé et que l'utilisateur peut modifier les vulnérabilités
  du parc. Un bouton « Créer le ticket de cette CVE » crée un ticket par CVE pour un logiciel du
  parc, même sous les seuils, limité aux machines et aux entités de l'utilisateur, puis suivi par la
  tâche planifiée comme les autres (#1266, étape 2). Ce ticket est noté « à la main » : il ne reçoit
  le suivi « plus aucune machine vulnérable » qu'une fois sa CVE vue par la tâche planifiée
  (colonnes `origin` et `seen_by_sync`, ajoutées à la table des tickets par CVE à la mise à
  jour). Jamais de doublon : le ticket par CVE ouvert,
  ou le ticket ouvert du logiciel qui signale déjà la CVE, s'ouvre à la place. Une CVE que la
  vérification du parc ne liste pas encore n'a pas de bouton : les actifs désignés par le
  rapprochement de l'inventaire s'affichent pour information (50 au plus). Mêmes droits que le
  ticket d'un logiciel (modifier les vulnérabilités du parc et créer un ticket).
