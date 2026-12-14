### Added

- **Import d'un registre des traitements rempli dans le modèle de la CNIL** (issue #1494, deuxième
  partie, RGPD article 30). Nouveau bouton **Importer un registre au format CNIL** sur la liste du
  registre : le modèle de registre simplifié de la CNIL rempli (`registre-traitement-simplifie.ods`,
  fichier du 18/02/2020) ou un export au format CNIL de GRC est lu, puis présenté en aperçu ligne
  par ligne (nouveau, à compléter, identique, non autorisé, avec les valeurs avant et après) ;
  seules les lignes cochées sont appliquées, sans jamais vider un champ. Coordonnées du
  responsable, du représentant et du DPO reprises pour l'entité choisie.
- Sécurité de l'import : droit de modifier le registre exigé, entité vérifiée, fichier OpenDocument
  seulement et borné (5 Mo, taux de compression, nombre d'onglets, de lignes et de colonnes), XML
  lu sans DOCTYPE ni entités et sans accès réseau, fichier jamais conservé ; chaque application
  est inscrite au journal d'audit.
