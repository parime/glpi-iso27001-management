### Préparer ses réponses au questionnaire cloud CAIQ (CSA CCM)

Vous proposez un service en ligne et vos clients vous demandent un « CAIQ » ? C'est le questionnaire de la
Cloud Security Alliance (CSA), tiré de sa matrice de mesures cloud, la CCM. GRC vous aide à préparer vos
réponses, à dire qui fait quoi entre vous et vos clients, et à garder les preuves.

La CSA réserve la version gratuite à la référence interne et interdit de la modifier ou de la redistribuer.
**GRC ne contient donc aucune question** : vous importez vous-même le fichier officiel. Lisez d'abord la
[FAQ de licence de la CSA](https://cloudsecurityalliance.org/artifacts/ccm-aicm-licensing-faq). Un usage
commercial, de conseil ou d'adaptation demande une licence.

1. Dans la configuration du plugin, onglet **Référentiels**, cochez **CSA CCM (Cloud Controls Matrix)** et
   enregistrez.
2. Dans le cadre **CSA CCM et CAIQ : votre fichier et vos services**, suivez le lien pour télécharger le
   paquet lisible par machine. Décompressez-le, puis décompressez l'archive OSCAL qu'il contient.
3. Dans **Créer ou importer un référentiel personnalisé**, choisissez le catalogue OSCAL (fichier JSON dont le
   nom finit par `oscal_catalog.json`). GRC vérifie le fichier et montre ce qui sera ajouté ; confirmez.
   Laissez ce référentiel personnalisé décoché : il ne sert qu'ici.
4. Revenez au cadre CSA CCM : choisissez le fichier importé, confirmez que votre organisation peut
   l'utiliser, indiquez les entités qui proposent un service (IaaS, PaaS ou SaaS), puis enregistrez.
5. Ouvrez **Politiques et procédures > Réponses CAIQ**. Les questions sont rangées par domaine. Choisissez
   une réponse et qui met en œuvre la mesure, puis enregistrez le domaine.
6. Cliquez sur le numéro d'une question pour expliquer votre réponse, écrire ce que le client doit faire,
   nommer un responsable et joindre les preuves dans l'onglet **Documents**. Une question sans objet doit
   être expliquée.
7. **Export CSV** donne vos réponses avec les numéros des questions. Recopiez-les dans le questionnaire
   officiel.
8. Pour interroger un prestataire cloud, dépliez **Poser les mêmes questions à un prestataire cloud**,
   cochez quelques domaines et créez le modèle. Il rejoint vos modèles de questionnaire fournisseur ; il ne
   contient que les numéros, le fournisseur lit les questions dans son propre exemplaire.

Une nouvelle version de la CCM est parue ? Importez-la comme nouvelle version du même référentiel, puis
enregistrez de nouveau le cadre CSA CCM : vos réponses sont gardées et les nouvelles questions ajoutées.

Ces réponses sont votre propre déclaration. GRC ne les vérifie pas, n'envoie rien au registre STAR et ne
donne aucune certification.
