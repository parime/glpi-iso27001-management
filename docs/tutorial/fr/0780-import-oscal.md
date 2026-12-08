### Importer un catalogue OSCAL comme référentiel personnalisé

Un référentiel publié au format OSCAL (catalogue JSON du NIST, version 1.2.3) s'importe directement,
sans passer par un tableur : exigences d'un groupe, d'un client ou d'un secteur, ou catalogue exporté
par une autre instance du plugin.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, bloc **Créer ou importer
   un référentiel personnalisé**.
2. Choisissez le fichier `.json` dans **Fichier CSV ou OSCAL**. Le nom et la version peuvent rester
   vides : ils sont repris du catalogue. Cliquez sur **Analyser le fichier**.
3. Le fichier est d'abord contrôlé par rapport au schéma officiel du NIST : un catalogue non conforme
   est refusé, avec les écarts trouvés, et rien n'est enregistré. Sinon, l'aperçu liste les exigences :
   chaque groupe donne le thème, chaque mesure une exigence (son libellé ou son identifiant comme code,
   son intitulé, son énoncé comme description, ses liens vers les mesures de l'Annexe A).
4. Cliquez sur **Confirmer l'import**. Le référentiel s'utilise ensuite comme un référentiel importé
   depuis un CSV ; l'import est tracé dans le journal d'audit.

Pour une nouvelle version du catalogue, cliquez sur **Nouvelle version** en face du référentiel :
les exigences sont rapprochées par code, mises à jour sans doublon, et celles qui ont disparu sont
marquées comme retirées avec leur statut conservé. Pour retenir une partie des mesures (profil OSCAL,
ligne de base), voir {{step:0790-profil-oscal}}.
