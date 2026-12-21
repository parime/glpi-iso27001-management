### Répondre aux questionnaires de sécurité de vos clients

Vos clients vous envoient des questionnaires de sécurité qui se ressemblent. La bibliothèque garde
une réponse validée par sujet, reliée à vos mesures, politiques et preuves, et la propose pour
chaque question d'un nouveau questionnaire.

1. Ouvrez GRC > **Politiques et procédures** > **Réponses aux questionnaires**, puis **Ajouter une
   réponse**. Exemple fictif : sujet « Chiffrement des données au repos », question type « Les
   données des clients sont-elles chiffrées au repos ? », texte de la réponse, mots-clés
   « chiffrement, au repos, AES ».
2. Reliez la réponse aux mesures de la SoA, aux politiques et aux preuves qui l'appuient, puis
   passez son statut à **Validée** : la personne, la date et la prochaine revue sont notées.
   Modifier le texte crée une nouvelle version (onglet **Versions**) à valider de nouveau.
3. Une preuve expirée (liée à la réponse, ou à une mesure ou une politique liée) est signalée sur la
   fiche et dans l'encadré **Réponses à vérifier** : renouvelez-la avant de répondre.
4. Cliquez sur **Questionnaires clients**, puis **Ajouter un questionnaire client** : nom, type de
   client (un fournisseur ou une entité de GLPI) et dates.
5. Dans l'onglet **Questions**, importez le fichier du client enregistré en CSV depuis votre
   tableur ; vérifiez les colonnes reconnues dans l'aperçu, puis importez. Une nouvelle version du
   fichier met les questions à jour sans doublon.
6. Cliquez sur **Répondre aux questions** : pour chaque question, les réponses validées dont les
   mots correspondent sont proposées, la meilleure d'abord. Choisissez-en une (son texte est repris)
   ou écrivez la vôtre, complétez au besoin et enregistrez chaque page.
7. Cliquez sur **Exporter le questionnaire rempli (CSV)** et envoyez le fichier à votre client. La
   fiche du fournisseur ou de l'entité garde l'historique de ses questionnaires.
