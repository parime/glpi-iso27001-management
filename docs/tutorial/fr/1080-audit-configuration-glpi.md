### Utiliser l'audit de configuration de GLPI comme preuve

Plusieurs mesures de l'Annexe A portent aussi sur GLPI lui-même : mots de passe, double
authentification, comptes à privilèges, journalisation, configuration. Le plugin Configuration GLPI
Auto (1.30.0 ou plus récent) audite ces réglages ; GRC lit son dernier audit et le montre sur les
mesures concernées.

1. Dans Configuration GLPI Auto, ouvrez la page **Audit de configuration** : chaque ouverture
   enregistre l'audit du jour. Pour ne pas y penser, activez son rapport périodique.
2. Dans GRC, ouvrez la fiche d'une mesure, par exemple A.8.2. Le cadre **Audit de configuration de GLPI
   (Configuration GLPI Auto)** donne la date et la validité de l'audit, la note de durcissement et les
   contrôles rattachés à la mesure, ceux en échec d'abord.
3. Un audit trop ancien est marqué **Expiré** : il ne compte plus comme preuve. Suivez le lien vers la
   page d'audit pour le refaire.
4. Quand un contrôle critique est en échec à deux audits de suite, **Proposer un écart** ouvre une
   non-conformité pré-remplie. Relisez-la, choisissez un responsable et une échéance, puis cliquez sur
   **Ajouter**. Rien n'est créé avant ; la fiche de la mesure cite ensuite l'écart ouvert.
5. Dans la configuration du plugin, onglet **Connecteurs**, réglez la durée de validité (30 jours par
   défaut) et les mesures couvertes par chaque contrôle, ou désactivez cette preuve.

Le cadre n'apparaît qu'aux profils qui peuvent ouvrir la page d'audit : lecture de la configuration de
GLPI et de Configuration GLPI Auto. Si aucun Blueprint n'a été appliqué, la dérive est indiquée comme
non évaluée. GRC ne modifie rien dans l'autre plugin.
