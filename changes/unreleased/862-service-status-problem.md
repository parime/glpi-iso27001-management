### Added

- **État des services : retour automatique au vert quand le Problème lié est résolu** (issue #862,
  dernier lot, mesures A.5.24 et A.5.26). Nouveau réglage **Repasser un service en opérationnel
  quand son Problème lié est résolu** (désactivé par défaut) dans le bloc **État des services** de
  l'onglet **Risques et incidents** de la configuration. Activé, la résolution ou la clôture du
  Problème GLPI lié à un service affiché le repasse aussitôt en **Opérationnel** (message vidé,
  Problème gardé pour l'historique), le bandeau de l'interface simplifiée disparaît et les abonnés
  (#1398) reçoivent la notification GLPI **Changement d'état d'un service**, par la file d'attente
  des courriels de GLPI, sans aucun envoi externe. Un service déjà opérationnel n'est pas touché ;
  un Problème rouvert puis résolu à nouveau joue de nouveau. L'historique et la colonne « Depuis »
  de **Assistance > Crise et continuité > État des services** marquent ce changement d'un badge
  **Automatique**, avec la personne qui a résolu le Problème. Désactivé, la page continue de
  proposer **Repasser en opérationnel** en un clic. Migration : colonne `is_automatic` ajoutée à
  l'historique des états.
