### Suivre la sécurité de vos comptes cloud avec Prowler ou ScoutSuite

Prowler et ScoutSuite sont deux outils libres qui relisent la configuration de vos comptes AWS,
Azure ou Google Cloud et signalent ce qui s'écarte des bonnes pratiques (CIS, ISO/IEC 27001). GRC
Manager ne se connecte jamais à vos comptes : vous lancez l'outil vous-même et vous importez son
rapport.

1. Lancez l'outil avec un compte en lecture seule, par exemple `prowler aws -M json-ocsf` (le
   fichier `*.ocsf.json` est dans le dossier `output`) ou `scout aws` (le fichier
   `scoutsuite-report/scoutsuite-results/scoutsuite_results_*.js`).
2. Ouvrez **Parc > Sécurité du parc**, groupe **Durcissement**, onglet **Sécurité du cloud
   public**. Dans **Importer un rapport cloud**, choisissez le fichier puis **Importer**. Pour
   essayer sans compte cloud, le lien **Télécharger un fichier d'exemple** donne un rapport fictif.
3. Le tableau **Constats ouverts par compte et par service** montre où sont les écarts. Les
   badges de gravité vont de Critique (rouge) à Information ; chaque constat indique s'il est
   **Nouveau** au dernier rapport ou **Toujours présent**.
4. Dans **Comptes cloud**, liez chaque compte à son fournisseur du registre (le plugin en propose
   un d'après le nom : vérifiez-le) puis **Relier**. La fiche du fournisseur, onglet **Sécurité**,
   montre alors les constats ouverts de ses comptes.
5. Cliquez sur un constat pour voir le détail, la correction conseillée par l'outil et ses
   références. **Proposer une non-conformité** ou **Proposer une action de traitement** (sur un
   risque choisi) crée la fiche, que vous complétez avec un responsable et une échéance.
6. Après la correction, relancez l'outil et importez le nouveau rapport : les constats disparus
   sont marqués **Corrigé**. Les mesures A.5.23 et A.8.9 affichent ces résultats comme preuve.
