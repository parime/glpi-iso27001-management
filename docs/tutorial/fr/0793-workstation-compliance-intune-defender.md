### Lire la conformité des postes dans Intune et Defender for Endpoint (mesures A.8.1, A.8.7, A.8.8)

Le plugin lit **en lecture seule** les appareils gérés par Microsoft Intune (conformité à vos
stratégies, chiffrement, dernière synchronisation) et les machines de Microsoft Defender for Endpoint
(état du capteur, niveau d'exposition, vulnérabilités), et les rapproche des ordinateurs GLPI. Rien
n'est jamais lancé ni modifié dans Intune ou Defender.

1. Utilisez l'application Microsoft Entra ID déjà déclarée pour la couverture MFA (voir
   {{step:0590-asset-security-in-assets-menu}} pour la place des écrans) ou créez-en une dans le
   centre d'administration Entra (**Inscriptions d'applications**).
2. Dans **Autorisations de l'API**, ajoutez la permission d'application Microsoft Graph
   **DeviceManagementManagedDevices.Read.All** pour Intune ; pour Defender, **API utilisées par mon
   organisation > WindowsDefenderATP**, permissions d'application **Machine.Read.All** et
   **Vulnerability.Read.All**. Accordez le consentement de l'administrateur. Intune exige une licence
   Intune active du locataire ; les vulnérabilités, Defender for Endpoint Plan 2.
3. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, bloc **Microsoft Entra ID et
   Microsoft Graph**, cochez **Lire Microsoft Intune** et/ou **Lire Microsoft Defender for Endpoint**,
   puis **Enregistrer** et **Tester la connexion** : le tableau des prérequis indique pour chaque
   lecture si la permission ou la licence manque.
4. Ouvrez **Parc > Sécurité du parc**, groupe **Durcissement**, onglet **Conformité des postes**, et
   cliquez sur **Lire maintenant**. L'onglet n'apparaît qu'une fois une lecture cochée.
5. Le cadre **Postes à traiter** liste les postes non conformes, non chiffrés, sans synchronisation
   depuis plus de 30 jours, très exposés, avec une vulnérabilité critique ou un capteur inactif. Les
   cadres **Ordinateurs GLPI absents d'Intune / de Defender** listent les postes non gérés : mettez les
   serveurs qui n'en ont pas besoin dans un statut exclu de l'audit de conformité.
6. Sur la fiche d'un ordinateur, la vue **Sécurité 360°** reprend son état Intune et Defender. Les
   mesures A.8.1, A.8.7, A.8.8 et A.8.24 affichent la preuve correspondante.
7. Pour des lectures régulières, cochez **Les lire automatiquement chaque jour** : la tâche
   automatique `endpointcompliance` est désactivée après l'installation.
