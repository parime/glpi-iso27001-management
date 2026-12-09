### Added

- **Abonnements à l'état des services** (issue #1398, suite de #862, mesures A.5.24 et A.5.26).
  Une personne connectée, y compris dans l'interface simplifiée et sans aucun droit sur le plugin,
  s'abonne aux services affichés de ses entités avec le bouton **Me prévenir des changements** :
  dans le bandeau de l'accueil, sur la page **Mes abonnements aux services** (lien du bandeau et
  onglet de ses **préférences**, sans nouvelle entrée de menu) ou sur l'onglet **État des
  services** de **Assistance > Crise et continuité**, qui montre aussi le nombre d'abonnés (et leur
  liste pour qui peut changer l'état). À chaque changement d'état fait par une personne (panne,
  perturbation, maintenance, retour à l'état opérationnel), les abonnés qui voient encore le
  service reçoivent la notification GLPI **Changement d'état d'un service** : modèle modifiable dans
  **Configuration > Notifications**, envoi par la file d'attente des courriels de GLPI, aucun autre
  canal. Un message modifié seul ne prévient personne. Réglage **Permettre aux utilisateurs de
  s'abonner aux services** (désactivé par défaut) dans le bloc **État des services** de l'onglet
  **Risques et incidents** de la configuration. La désinstallation supprime la table, le réglage, la
  notification et son modèle.
