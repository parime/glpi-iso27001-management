### Mesurer la couverture de l'authentification multifacteur (mesures A.8.5 et A.5.17)

L'auditeur demande quels comptes, et surtout quels administrateurs et accès distants, sont protégés
par une authentification multifacteur (MFA). Le plugin lit la double authentification de GLPI et
les méthodes que vous importez depuis votre fournisseur d'identité ; il ne modifie rien et ne lit
jamais de secret. Il faut le droit du plugin et la lecture native des utilisateurs.

1. Ouvrez Revue des accès > **Couverture MFA**. L'encadré « À quoi sert cette page ? » rappelle
   ce qui est attendu.
2. Les compteurs donnent le taux de MFA de tous les comptes actifs de vos entités, des
   **administrateurs** (profil qui peut modifier la configuration ou les profils de GLPI, ou rôle
   d'administrateur déclaré par le fournisseur) et des **comptes à accès distant**.
3. Dans **Méthodes enregistrées chez votre fournisseur d'identité**, choisissez le fournisseur
   (Microsoft Entra ID, Okta, Google Workspace, solution sur site) et importez son export CSV. Pour
   Entra ID : Protection > Méthodes d'authentification > Détails de l'inscription des utilisateurs,
   télécharger. Pour un autre outil : une ligne par compte avec les colonnes `login` ou `email`,
   `methods` (ou `mfa` oui/non), et au choix `admin`, `remote_access`, `excluded`,
   `exclusion_reason`. Les comptes sont rapprochés par identifiant, adresse e-mail ou partie de
   l'UPN avant le @ ; ceux qui ne correspondent à aucun compte GLPI sont listés à part.
   Pour Entra ID, vous pouvez aussi lire le rapport directement : inscrivez une application dans
   le centre d'administration Entra, donnez-lui la permission d'application AuditLog.Read.All avec
   le consentement de l'administrateur et créez un secret client. Ouvrez ensuite Configuration >
   Plugins > GRC Manager, onglet **Connecteurs** (ou le bouton **Régler la connexion** du cadre
   **Lire directement Microsoft Entra ID (Microsoft Graph)**), saisissez le locataire,
   l'identifiant d'application et le secret dans **Microsoft Entra ID et Microsoft Graph** puis
   enregistrez ; **Tester la connexion** les vérifie sans rien lire. De retour sur la page,
   **Lire maintenant dans Microsoft Graph** remplace l'import Entra ID de l'entité ; rien n'est
   écrit dans Entra ID.
   Si le locataire est partagé avec d'autres sociétés, remplissez **Domaines UPN autorisés**
   (par exemple `exemple.fr, filiale.exemple.fr`) : seuls les comptes dont l'UPN se termine
   exactement par l'un de ces domaines sont lus et comptés. Un sous-domaine se liste à part.
4. Pour **Okta** et **Google Workspace**, la lecture directe remplace aussi l'export CSV, toujours
   en lecture seule. Dans l'onglet **Connecteurs** de la configuration : bloc **Okta : facteurs
   MFA**, saisissez le domaine de l'organisation (par exemple `exemple.okta.com`) et un jeton d'API
   créé par un administrateur en lecture seule (Security > API > Tokens) ; bloc **Google
   Workspace : validation en deux étapes**, collez la clé JSON d'un compte de service dont l'ID
   client a reçu, dans la console d'administration Google, la délégation au niveau du domaine
   pour le seul champ d'application `admin.directory.user.readonly`, et l'adresse d'un
   administrateur qui peut lire les utilisateurs. Le jeton et la clé sont chiffrés et jamais
   réaffichés. Sur la page, le cadre **Lire directement Okta et Google Workspace** propose
   **Lire maintenant** pour chacun. Google indique seulement si le compte est inscrit à la
   validation en deux étapes, pas la méthode : un SMS n'y est donc pas signalé comme méthode
   faible.
5. Pour que la couverture reste à jour sans clic, cochez dans chaque bloc **Lire les méthodes MFA
   automatiquement** et choisissez l'entité où ranger le résultat. L'action automatique
   « mfasync » est désactivée par défaut ; elle tourne une fois par jour dès qu'un fournisseur est
   coché (fréquence modifiable depuis le lien **Ouvrir l'action automatique**). Une lecture en
   erreur ou incomplète ne remplace rien.
6. Choisissez les groupes GLPI des utilisateurs du VPN ou du bureau à distance dans Configuration >
   Plugins > GRC Manager, onglet **Personnes et politiques**, cadre **Quels comptes ont un accès
   distant ?** (le bouton **Modifier les réglages** de la page y mène).
7. La liste commence par les **écarts** : administrateur sans MFA, accès distant sans MFA, SMS,
   appel ou e-mail seul, compte exclu sans justification. Traitez-les dans votre fournisseur
   d'identité, puis importez un nouvel export.
8. Sur la fiche des mesures A.8.5 et A.5.17, le cadre « Couverture MFA » montre les taux, le nombre
   d'administrateurs sans MFA et la date du calcul. Le tableau de bord propose la carte
   « Administrateurs protégés par MFA (%) », les indicateurs de risque la source « Administrateurs
   sans MFA », et la page Hygiène des comptes rappelle leur nombre.
