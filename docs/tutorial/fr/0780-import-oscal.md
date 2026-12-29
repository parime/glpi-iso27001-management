### Importer un catalogue OSCAL comme référentiel personnalisé

Un référentiel publié au format OSCAL (catalogue du NIST, version 1.2.3, en JSON, XML ou YAML) s'importe directement,
sans passer par un tableur : exigences d'un groupe, d'un client ou d'un secteur, ou catalogue exporté
par une autre instance du plugin.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, bloc **Créer ou importer
   un référentiel personnalisé**.
2. Choisissez le fichier `.json`, `.xml` ou `.yaml` dans **Fichier CSV ou OSCAL** : le format est
   reconnu d'après le contenu. Le nom et la version peuvent rester vides : ils sont repris du
   catalogue. Cliquez sur **Analyser le fichier**.
3. Le fichier est d'abord contrôlé par rapport au schéma officiel du NIST (schéma XSD pour le XML,
   schéma JSON pour le JSON et le YAML) : un catalogue non conforme est refusé, avec les écarts
   trouvés, et rien n'est enregistré. Un XML qui déclare un DOCTYPE ou des entités est refusé. Sinon, l'aperçu liste les exigences :
   chaque groupe donne le thème, chaque mesure une exigence (son libellé ou son identifiant comme code,
   son intitulé, son énoncé comme description, ses liens vers les mesures de l'Annexe A). Un
   paramètre cité dans un texte y est remplacé par sa valeur ; si le catalogue la laisse à fixer, son
   libellé ou les choix proposés s'affichent entre crochets.
4. Cliquez sur **Confirmer l'import**. Le référentiel s'utilise ensuite comme un référentiel importé
   depuis un CSV ; l'import est tracé dans le journal d'audit.

Pour une nouvelle version du catalogue, cliquez sur **Nouvelle version** en face du référentiel :
les exigences sont rapprochées par code, mises à jour sans doublon, et celles qui ont disparu sont
marquées comme retirées avec leur statut conservé. Pour retenir une partie des mesures (profil OSCAL,
ligne de base), voir {{step:0792-profil-oscal}}.

**Grands catalogues** : 16 Mo au plus en JSON ou XML, 8 Mo en YAML, et 2 000 exigences. Le serveur peut
accepter moins : le bloc l'indique, et son administrateur relève alors `upload_max_filesize` et
`post_max_size` dans la configuration de PHP. Pour un référentiel de plus de 450 exigences, relevez
aussi `max_input_vars` (1 000 par défaut dans PHP, deux champs par exigence), sinon les derniers
statuts saisis ne sont pas enregistrés.
