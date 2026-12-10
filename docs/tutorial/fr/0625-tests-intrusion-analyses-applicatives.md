### Suivre les constats des tests d'intrusion et des analyses applicatives

Un test d'intrusion ou une analyse d'application web trouve des failles que le scanner réseau ne
voit pas : injection, en-têtes de sécurité absents, fichiers exposés, services ouverts sans raison.
Le plugin lit les résultats de **ZAP**, **Nuclei** et **Nmap** (gratuits), de **Burp Suite**
Professional et d'un **CSV générique** pour tout autre outil ou le rapport d'un prestataire. GLPI
ne lance aucune analyse : il lit seulement les fichiers que vous importez. Pour en faire une preuve
de la mesure A.8.29 (tests de sécurité) :

1. Exportez les résultats :
   - **ZAP** : rapport **Traditional JSON Report** ou **Traditional XML Report** (menu Report, ou
     option `-J` ou `-x` des analyses prêtes à l'emploi) ;
   - **Nuclei** : lancez l'analyse avec `-jsonl -o resultats.jsonl` (ou `-json-export
     resultats.json`) ;
   - **Nmap** : lancez l'analyse avec `-oX resultats.xml` ; chaque port ouvert devient un constat
     faible, à revoir (service attendu ou non) ;
   - **Burp Suite** : sélectionnez les problèmes, puis **Report issues**, format **XML** ;
   - **CSV générique** : une ligne par constat, colonnes `host`, `name` et `severity` (critical,
     high, medium, low, ou un score CVSS), et au besoin `port`, `test_id`, `cve`, `solution`,
     `location`, `tool` et `date` (AAAA-MM-JJ). Séparateur virgule ou point-virgule.
2. Ouvrez **Parc > Sécurité du parc**, carte **Vulnérabilités**, puis **Rapports des scanners de
   vulnérabilités**. Importez le fichier : le format est reconnu tout seul. Les liens **Télécharger
   un fichier d'exemple** donnent un fichier fictif pour chaque outil.
3. Pour un rapport remis sous forme de document, dépliez **Ajouter un constat à la main** : hôte
   ou adresse web, intitulé, gravité, date du constat, et au besoin l'adresse concernée, l'outil
   ou le prestataire, les CVE, l'ordinateur et la solution.
4. Dans la liste des constats, le filtre **Source** sur **Tests d'intrusion et analyses
   applicatives** n'affiche que ces constats. Chacun montre l'adresse concernée, la confiance
   donnée par l'outil et son échéance de correction d'après les délais par gravité du plugin
   (**Configuration**, onglet **Parc**). **Proposer un ticket** crée un ticket avec le constat et
   sa solution, même sans ordinateur rattaché ; rien n'est créé sans ce clic.
5. Après la correction, cliquez sur **Enregistrer un contre-test** : date, résultat (**Corrigé** ou
   **Toujours présent**) et commentaire. « Corrigé » clôt le constat à cette date ; le badge du
   contre-test reste visible dans la colonne **Suivi**.

Par défaut, un constat est aussi clos quand un rapport plus récent du même outil sur le même hôte
ne le montre plus. Si les tests sont faits par un prestataire, cochez dans **Configuration**,
onglet **Parc**, **Ne clore un constat de test de sécurité qu'après un contre-test daté**. La fiche
de la mesure A.8.29 montre les constats ouverts par gravité, ceux dont l'échéance est dépassée, les
constats corrigés et le nombre de contre-tests des douze derniers mois.
