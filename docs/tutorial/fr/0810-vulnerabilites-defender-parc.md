### Suivre les vulnérabilités de Defender for Endpoint dans les vulnérabilités du parc (mesure A.8.8)

Quand la lecture de Microsoft Defender for Endpoint est cochée (voir
{{step:0790-workstation-compliance-intune-defender}}), ses vulnérabilités suivent le même cycle que
celles de SentinelOne et de la veille des logiciels. Rien n'est écrit chez Microsoft.

1. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Microsoft Entra ID et
   Microsoft Graph**, la case **Verser les vulnérabilités de Defender dans le suivi des vulnérabilités
   du parc** est cochée par défaut. Décochez-la pour garder ces vulnérabilités dans la seule page
   Conformité des postes : la source Defender est alors retirée du suivi.
2. Après une lecture de Defender (bouton **Lire maintenant** de la conformité des postes ou lecture
   automatique quotidienne), ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**. Le cadre
   **Détectées sur les ordinateurs (SentinelOne, Defender for Endpoint)** donne une ligne par
   ordinateur et par CVE, avec les logiciels touchés et le correctif KB quand Defender le connaît.
3. Une CVE vue sur le même ordinateur par Defender et par SentinelOne, ou aussi trouvée par la veille,
   reste une seule ligne : la colonne **Sources** affiche **Defender for Endpoint** à côté des autres.
4. Defender ne donne pas de score CVSS : le score de NVD est repris quand la veille connaît la CVE,
   sinon la gravité de Defender (critique, élevée, moyenne, faible) fixe le délai de correction. Le
   badge KEV et l'EPSS s'affichent comme pour les autres lignes.
5. Avec la création automatique des tickets du parc activée (seuils KEV, CVSS, EPSS), la tâche
   planifiée crée un ticket par CVE et par entité, qui lie les ordinateurs touchés ; un ordinateur
   touché plus tard rejoint le ticket encore ouvert. Une CVE qui a déjà un ticket ouvert de la veille
   n'en reçoit pas un second. Le bouton **Créer un ticket** d'une ligne reste disponible.
6. Quand Defender ne signale plus une vulnérabilité, elle passe corrigée à la lecture complète
   suivante ; une lecture en échec garde la précédente.
