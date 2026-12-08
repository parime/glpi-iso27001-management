### Added

- **Vulnérabilités du parc : statut de chaque version installée** (issues #1350, #1351 et #1352,
  partie de #1292, mesure A.8.8). La page des vulnérabilités du parc ajoute le cadre « Statut des
  versions installées » : à jour, à mettre à jour, action requise ou inconnu, avec la raison sur
  chaque ligne (référence utilisée, sa source, sa date, fin du délai).
  - Chrome et Edge sont comparés à la version publiée par l'éditeur pour la plateforme des machines
    (Windows, macOS, Linux) : API VersionHistory de Google (version stable déployée pour tous les
    utilisateurs, pas l'Early Stable) et liste de mises à jour de Microsoft Edge. Une réponse
    inattendue, ou une liste dont la dernière publication date de plus de 45 jours, est ignorée.
    Les mêmes requêtes pour toutes les installations, une fois par jour : rien de l'inventaire
    n'est envoyé.
  - Délai de déploiement : une version dépassée reste « à mettre à jour » pendant 7 jours (réglable)
    après la publication de la version plus récente, puis passe « action requise ». Pas de délai
    quand une CVE exploitée (CISA KEV) ou une CVE de score CVSS 7 ou plus touche la version exacte.
  - Les autres logiciels sont comparés à la version la plus récente trouvée dans GLPI. Cette
    référence faible peut rendre une version « à mettre à jour », jamais « action requise ».
- Réglages dans Configuration > Plugins > GRC Manager, onglet Parc, bloc « Statut des versions
  installées » (versions des éditeurs activées par défaut, lues seulement si l'enrichissement NVD
  l'est ; délai de déploiement de 0 à 90 jours).
