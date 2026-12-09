### Added

- **Vulnérabilités du parc : Microsoft Defender for Endpoint comme source** (issue #1410, mesure
  A.8.8). Les couples machine et CVE lus dans Defender for Endpoint
  (`/api/vulnerabilities/machinesVulnerabilities`, lecture de la conformité des postes #839)
  alimentent le cadre **Détectées sur les ordinateurs (SentinelOne, Defender for Endpoint)** de la
  page Vulnérabilités du parc. Une même CVE sur le même ordinateur, signalée par Defender et
  SentinelOne ou trouvée par la veille, reste une seule ligne : la colonne **Sources** affiche
  « Defender for Endpoint » à côté des autres. Première détection, échéance de la politique de
  délais de correction (#601), KEV, EPSS, dérogation et ticket à la demande s'appliquent comme pour
  SentinelOne. Defender ne donnant pas de score CVSS, le score de NVD est repris quand la veille le
  connaît, sinon la gravité de Defender fixe le niveau d'échéance. Une vulnérabilité que Defender
  ne signale plus passe corrigée à sa lecture complète suivante (une lecture en échec garde la
  précédente). Réglage **Verser les vulnérabilités de Defender dans le suivi des vulnérabilités du
  parc**, activé par défaut, dans le bloc Microsoft Entra ID de l'onglet Connecteurs : décoché, ou
  après **Supprimer les lectures**, la source Defender est retirée du suivi. Rien n'est écrit chez
  Microsoft.
- **Tickets automatiques des vulnérabilités détectées sur les ordinateurs** (issue #1410).
  Avec la création automatique des tickets du parc activée, la tâche planifiée des vulnérabilités
  du parc crée, avec les mêmes seuils (KEV, CVSS, EPSS) et le même plafond par passage, un ticket
  par CVE et par entité qui lie les ordinateurs touchés (SentinelOne et Defender for Endpoint). Un
  ordinateur touché plus tard rejoint le ticket encore ouvert, avec un suivi. Pas de second ticket
  pour une CVE qui a déjà un ticket ouvert de la veille (par logiciel ou par CVE, #1266).
- Les scores EPSS des CVE détectées sur les ordinateurs sont désormais lus avec ceux de la veille.
- Table `glpi_plugin_grcmanager_defendervulnerabilities` (dernière lecture des vulnérabilités de
  Defender) et colonne `is_auto_ticket` de `glpi_plugin_grcmanager_endpointvulnerabilities`, créées
  à l'installation et à la mise à jour, supprimées à la désinstallation.
