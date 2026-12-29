### Recopier les réglages de GRC d'une instance à l'autre avec un fichier YAML (clause 7.5.3)

Les réglages du plugin peuvent être enregistrés dans un fichier lisible : vous gardez ainsi leurs
versions (dans un dépôt Git par exemple), vous les faites relire avant un changement, ou vous les
recopiez d'une instance de test vers la production.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Général**, cadre **Réglages en fichier
   (YAML)**. Il n'apparaît qu'avec le droit de modifier la configuration du plugin.
2. Cliquez sur **Exporter les réglages** : le fichier `grcmanager-settings-<date>.yaml` contient la
   matrice des risques et ses libellés, les délais et seuils, les modules et référentiels activés et
   les réglages des connecteurs, triés par nom. Les mots de passe, jetons et clés n'y sont jamais :
   ils sont remplacés par le repère `<secret not exported>`.
3. Sur l'autre instance, même cadre, choisissez le fichier puis cliquez sur **Montrer les
   différences**. Rien n'est encore changé : la page **Importer un fichier de réglages** liste chaque
   changement proposé avec la valeur actuelle et la valeur du fichier.
4. Décochez les lignes à ne pas reprendre, puis cliquez sur **Appliquer les lignes cochées**. Chaque
   réglage changé est inscrit au **journal d'audit** (valeur avant, valeur après).

Les lignes refusées sont listées avec leur raison et ne sont jamais appliquées : clé inconnue de
cette instance (l'import ne crée aucun réglage et n'écrit jamais la configuration de GLPI ; ouvrez
et enregistrez d'abord le cadre du module concerné), valeur invalide, secret saisi dans le fichier,
groupe ou entité absent, ou autre taille de matrice (changez-la d'abord avec **Changer la taille de
la matrice**, onglet **Risques**). Le repère d'un secret garde la valeur en place : saisissez les
secrets de la production dans leurs cadres. L'adresse, la région ou la vérification du certificat
d'un connecteur dont le secret est déjà enregistré ne se changent pas par le fichier : faites-le
dans le cadre du connecteur, en saisissant de nouveau le secret. Les identifiants de groupes, d'entités ou de processus
désignent les objets de l'instance d'origine : vérifiez-les dans l'aperçu.

Appliquer un fichier exige aussi les droits de modifier la configuration générale de GLPI et les
registres sensibles, comme les cadres des réglages concernés.
