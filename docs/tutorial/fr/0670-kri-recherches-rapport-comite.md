### Alimenter un KRI par une recherche enregistrée et préparer le rapport trimestriel au comité (clauses 9.1 et 9.3)

Un indicateur de risque (KRI) peut compter les résultats d'une recherche enregistrée de GLPI : par
exemple les tickets de sécurité ouverts depuis plus de 30 jours, ou les ordinateurs sans antivirus.

1. Dans GLPI, faites la recherche voulue (Parc > Ordinateurs, Assistance > Tickets...), puis
   enregistrez-la (icône d'étoile, « Enregistrer la recherche »). Gardez-la privée ou rendez-la
   publique.
2. Ouvrez GRC > Analyses de risques > Indicateurs de risque (KRI), créez un indicateur, choisissez
   la source **Recherche enregistrée de GLPI (nombre de résultats)** puis la recherche dans le champ
   **Recherche enregistrée**, et fixez les seuils orange et rouge. Le sens (une valeur haute ou
   basse est mauvaise) et l'unité restent à votre choix.
3. Seules vos recherches et les recherches publiques sont proposées, sur un type d'élément que vous
   lisez en entier (par exemple « voir tous les tickets », pas seulement les vôtres) ; les types des
   plugins et les éléments à visibilité personnelle (notes, base de connaissances) sont exclus.
4. Le nombre de résultats est compté sur l'entité du KRI et ses sous-entités, avec les droits de la
   personne qui a choisi la recherche (affichée sous **Mesuré avec les droits de**). Elle seule peut
   **Relever maintenant** ; l'action automatique quotidienne (en mode ligne de commande, celui que
   conseille GLPI) relève l'indicateur pour tous. Un
   collègue ne voit ce KRI (fiche, liste, tableau de bord, alertes) que s'il remplit les mêmes
   conditions : rien n'est révélé de ce qu'il ne pourrait pas voir.
5. Ouvrez GRC > Analyses de risques > **Rapport au comité des risques**. Pour l'entité active et ses
   sous-entités, la page montre les risques de sécurité de l'information et les risques fournisseurs
   ouverts par niveau, avec leur carte, les actions de traitement en retard et chaque KRI, comparés
   au trimestre précédent (en rouge quand la situation se dégrade).
6. Choisissez le trimestre puis **Télécharger le rapport (PDF)** pour le comité de direction. Le
   trimestre en cours montre les chiffres du jour ; un trimestre passé, la situation enregistrée à
   son dernier jour par l'action automatique quotidienne.
7. Dans le tableau de bord, chaque chiffre des risques (risques ouverts, par niveau, par catégorie, à
   revoir, sans plan de traitement, actions de traitement en retard, au-dessus de l'appétence ou de
   la tolérance, fournisseurs à risque élevé, KRI) ouvre la liste exacte qu'il compte, avec vos
   droits habituels. Les actions de traitement ont leur liste dans GRC > Risques > **Actions de
   traitement des risques** ; une action s'ouvre sur la fiche de son risque.
8. Dans le rapport au comité, les chiffres du trimestre en cours (risques ouverts, par niveau,
   identifiés pendant le trimestre, actions en retard, cases de la carte) ouvrent eux aussi leur
   liste, limitée à l'entité du rapport. Affichez pour cela l'entité active avec ses sous-entités
   (sélecteur d'entité de GLPI) : le rapport vous le rappelle sinon.
