### Added

- **Conformité de configuration : Lynis, dossier surveillé et carte du tableau de bord** (issue #933,
  suite de #781, mesure A.8.9). La page Sécurité technique > **Conformité de configuration** importe
  aussi les résultats de **Lynis** : rapport `lynis-report.dat` ou journal `lynis.log`, reconnus
  d'après leur contenu. Un avertissement de Lynis compte comme une règle de gravité haute, une
  suggestion comme une règle de gravité basse ; le taux est la part des tests exécutés sans constat
  et l'indice de durcissement est gardé comme score de l'outil. Même rapprochement avec les
  ordinateurs, même détection des doublons, mêmes tickets de remédiation qu'avec OpenSCAP. Un
  fichier d'exemple Lynis (vraie analyse rendue anonyme) est téléchargeable. Nouveau bloc
  **Conformité de configuration : dossier surveillé** dans Configuration > Plugins > GRC Manager,
  onglet **Connecteurs** : dossier sous le dossier des fichiers de GLPI (sans remontée de chemin ni
  lien symbolique qui en sortirait), action automatique `configscanimport` (toutes les heures,
  **désactivée par défaut**) qui importe les fichiers déposés puis les range dans `imported` ou
  `rejected`, bouton « Importer le dossier maintenant ». Nouvelle carte du tableau de bord
  « Ordinateurs avec une règle de configuration de gravité haute en échec », qui ouvre la liste
  filtrée de ces ordinateurs. CIS-CAT : ses rapports ARF suivent le format SCAP standard déjà lu,
  mais aucun fichier CIS-CAT réel n'a pu être vérifié ; les formats CSV et JSON de CIS-CAT ne sont
  pas lus (colonnes et champs non publiés par le CIS).
