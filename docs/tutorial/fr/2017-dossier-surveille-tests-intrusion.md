### Faire lire les rapports de tests d'intrusion automatiquement

Vos analyses ZAP, Nuclei, Nmap ou Burp Suite tournent chaque nuit ? Déposez leurs rapports dans un dossier du serveur :
GLPI les lit seul, avec les mêmes contrôles qu'un import à la main
(voir {{step:0625-tests-intrusion-analyses-applicatives}}). C'est désactivé tant que vous ne réglez aucun dossier.

1. La personne qui administre le serveur crée un dossier, hors du dossier web et du dossier des fichiers de GLPI. Elle
   donne le droit de lecture au compte qui lance les actions automatiques, puis ajoute une ligne dans
   `config/local_define.php` :

   ```php
   define('PLUGIN_GRCMANAGER_SCAN_DIRS', ['/srv/grc-scans']);
   ```

   Les actions automatiques doivent tourner en ligne de commande : une tâche du serveur lance `php front/cron.php`
   toutes les minutes ou toutes les cinq minutes. Rien n'est lu depuis une page web.
2. Dans **Configuration**, onglet **Parc**, bloc **Tests d'intrusion : dossiers surveillés**, cliquez sur **Ajouter un
   dossier surveillé**. Donnez un nom, le dossier, l'entité des constats et, si vous voulez, le test d'intrusion du
   calendrier de conformité. GLPI ne devine jamais l'entité ni le test.
3. Choisissez ce que devient un fichier lu : il reste à sa place, ou il est rangé dans le sous-dossier `imported` ou
   `rejected`. GLPI ne supprime jamais un fichier.
4. Cochez **Lire ce dossier toutes les heures** et enregistrez.
5. Ouvrez la page des rapports de scanners : la carte **Rapports lus automatiquement** montre chaque fichier, son
   résultat et la raison d'un refus.

Un fichier est lu quand il n'a pas changé depuis deux minutes. Le même rapport déposé deux fois ne crée aucun doublon.
Un fichier refusé n'empêche pas de lire les suivants. Un échec est signalé une seule fois par la notification
« Rapports de tests de sécurité non lus », à régler dans Configuration > Notifications.

Vos décisions restent : un risque accepté, un faux positif ou un contre-test n'est jamais effacé par une lecture
(voir {{step:2012-suites-des-constats-et-preuves}}).

**Vulnérabilités trouvées par Nmap.** Lancez par exemple
`nmap -sV --script vuln,vulners --script-args vulns.showall -oX rapport.xml portail.example.test`. Le plugin lit les
vulnérabilités que les scripts signalent, avec leur CVE. Sans `vulns.showall`, un script ne dit rien quand la
vulnérabilité a disparu : le constat reste alors ouvert jusqu'à un contre-test.
