### Added

- **Réponses aux questionnaires de sécurité des clients** (issue #544). Nouvelle sous-page
  **Réponses aux questionnaires** de la rubrique Politiques et procédures : une bibliothèque de
  réponses validées et versionnées (sujet, question type, texte, mots-clés, propriétaire, prochaine
  revue fixée à douze mois de la validation par défaut), reliées aux mesures de la SoA, aux
  politiques et aux validités de preuves. Modifier le texte crée une nouvelle version, à valider de
  nouveau (onglet **Versions**) ; une réponse dont une preuve a expiré (liée directement, ou
  rattachée à une mesure ou une politique liée) est signalée sur sa fiche, dans l'encadré
  « Réponses à vérifier » et dans les réponses proposées. Depuis la même page, **Questionnaires
  clients** : un questionnaire par client (fournisseur ou entité de GLPI), import du fichier CSV du
  client avec aperçu et colonnes reconnues (code, section, question, réponse), réimport sans
  doublon, réponses validées proposées par mots-clés pour chaque question, puis export du fichier
  du client rempli. Historique des questionnaires d'un client dans l'onglet **Questionnaires
  clients** de sa fiche fournisseur ou entité. Sens inverse des questionnaires envoyés aux
  fournisseurs (Sécurité des fournisseurs), qui ne changent pas. Le menu est gardé en session : la
  sous-page apparaît à la connexion suivante.
