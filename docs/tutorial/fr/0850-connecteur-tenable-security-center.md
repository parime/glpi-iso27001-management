### Relier Tenable Security Center (lecture seule) pour suivre les vulnérabilités du parc

Tenable Security Center (anciennement Tenable.sc) rassemble les résultats de vos scanners Nessus.
Le plugin lit ses vulnérabilités et ses hôtes, sans jamais rien y modifier, et les rattache aux
ordinateurs de GLPI : plus besoin d'exporter les fichiers `.nessus` à la main.

1. Dans Tenable Security Center (version 5.13 ou ultérieure), un administrateur autorise les clés
   d'API : **System > Configuration > Security**, **Allow API Keys**
   ([documentation de Tenable](https://docs.tenable.com/security-center/Content/APIKeyAuthentication.htm)).
2. Créez pour GLPI un utilisateur dont le rôle ne peut que consulter les données (aucune analyse,
   aucune modification), avec accès aux dépôts à lire. Générez ses clés d'API et copiez aussitôt la
   **clé d'accès** et la **clé secrète**.
3. Dans Configuration > Plugins > GRC Manager, onglet **Connecteurs**, carte **Connecteur Tenable
   Security Center** : saisissez l'adresse (en HTTPS, sans `/rest`), collez les deux clés, choisissez
   l'entité des constats, puis **Enregistrer**. Laissez **Vérifier le certificat du serveur** coché,
   sauf pour un certificat auto-signé sur un réseau de confiance. Un serveur sur une adresse interne
   demande d'autoriser les adresses internes (carte **Connexions sortantes**).
4. Cliquez **Tester la connexion** : la version, le compte des clés et son rôle, et l'état de chaque
   lecture s'affichent. La liste des dépôts apparaît : ne cochez rien pour tout lire, ou choisissez
   les dépôts à suivre et enregistrez.
5. Activez **Lire Tenable Security Center automatiquement** pour une lecture par jour, ou ouvrez
   **Parc > Sécurité du parc**, carte **Vulnérabilités**, **Rapports des scanners de
   vulnérabilités**, et cliquez **Lire maintenant** dans la carte **Tenable Security Center**.
6. Les vulnérabilités (de faible à critique) apparaissent dans les **Constats** avec le scanner
   **Tenable Security Center**, rattachées à l'ordinateur de même nom ou de même adresse IP, avec la
   date de première détection, le délai de correction et **Créer un ticket**. Une vulnérabilité que
   Security Center ne voit plus passe **corrigée** à la lecture suivante. La carte **Tenable Security
   Center** liste les machines analysées qui n'ont aucun ordinateur dans GLPI : ajoutez-les à
   l'inventaire (mesure A.5.9).

Seules des lectures partent vers Tenable Security Center. Sa documentation ne connaît aucune
requête GET pour les vulnérabilités : le plugin utilise sa requête d'analyse (`POST
/rest/analysis`), qui ne modifie rien, et aucune autre requête POST.
