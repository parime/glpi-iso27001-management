### Importer les rapports d'un scanner de vulnérabilités

Les vulnérabilités du parc viennent d'abord des logiciels inventoriés. Un scanner réseau en trouve
d'autres : services exposés, protocoles obsolètes, fichiers sensibles. Le plugin lit les rapports
de Greenbone Community Edition (OpenVAS), gratuit, et ceux de Tenable Nessus, Qualys VM et Rapid7
InsightVM. Il ne lit que des fichiers : il ne lance aucune analyse et n'appelle aucun de ces
outils. Pour en faire une preuve de la mesure A.8.8 :

1. Exportez le rapport d'une analyse terminée :
   - **Greenbone** : ouvrez le rapport, choisissez **Télécharger** et le format **XML** ;
   - **Nessus** : dans l'analyse, choisissez **Report**, puis le format **Nessus** (fichier
     `.nessus`) ;
   - **Qualys** : générez un rapport de scan par hôte au format **XML**, puis téléchargez-le ;
   - **InsightVM** : créez un rapport au format **CSV Export** avec au moins les colonnes
     **Asset IP Address**, **Vulnerability ID** et **Vulnerability Test Result Code** (ajoutez
     **Asset Names**, **Vulnerability Title**, **Vulnerability CVE IDs**, **Vulnerability CVSSv3
     Score**, **Service Port** et **Vulnerability Test Date** pour un constat complet).
2. Dans GLPI, ouvrez **Parc > Sécurité du parc**, carte **Vulnérabilités**, puis **Rapports des
   scanners de vulnérabilités**. Les liens **Télécharger un fichier d'exemple** donnent un rapport
   fictif pour chaque outil.
3. Choisissez le fichier et cliquez sur **Importer** : le format est reconnu tout seul. Chaque
   constat est rattaché à l'ordinateur GLPI de même nom ou de même adresse IP. Les hôtes non
   reconnus sont listés dans **Hôtes analysés non rattachés à un ordinateur** : choisissez
   l'ordinateur et cliquez sur **Rattacher**, les imports suivants reprendront ce choix.
4. Traitez d'abord les constats critiques et élevés. La colonne **Échéance de correction** compare
   chaque constat aux délais du plugin (**Configuration**, onglet **Parc**, délais de correction des
   vulnérabilités). Le bouton **Proposer un ticket** crée un ticket lié à l'ordinateur, avec le
   constat et sa solution. Rien n'est créé sans ce clic.
5. Après l'analyse suivante, importez le nouveau rapport. La colonne **Suivi** indique pour chaque
   constat s'il est **Apparu**, **Présent depuis** quelques jours ou **Corrigé**. L'**Historique des
   imports** compte, pour chaque analyse, les constats apparus, toujours présents et corrigés.

Un constat dont les CVE sont déjà connues du parc pour le même ordinateur (veille des logiciels ou
EDR) porte le badge **Déjà connue du parc** ; un constat qu'un autre scanner signale aussi porte le
badge **Aussi vu par**. Ni l'un ni l'autre n'est compté deux fois dans l'onglet **Sécurité 360°**
de l'ordinateur. Les constats ouverts apparaissent aussi sur la fiche de la mesure A.8.8 ; le KRI
« Constats critiques ou élevés ouverts (scanner) » suit leur nombre dans le temps.
