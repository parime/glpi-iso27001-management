### Protéger les résultats des formations : seuil de répondants et résultats nominatifs (A.6.3)

Les résultats d'une formation sont des données personnelles. Avec trois participants, un taux de
réussite de 67 % laisse deviner qui a échoué ; et tous ceux qui lisent les formations n'ont pas
besoin de connaître la note de chacun.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Personnes et politiques**, cadre
   **Formations : confidentialité des résultats**.
2. Réglez le **Nombre minimal de répondants** (5 par défaut) puis cliquez sur **Sauvegarder**. Sous ce
   nombre, les taux de réussite et les statistiques par question (étape
   {{step:0790-formation-multi-reponses-statistiques}}) affichent le badge **Pas assez de répondants
   pour afficher un taux**, à l'écran, dans le tableau de bord et dans les exports PDF et CSV.
3. Ouvrez **Administration > Profils**, choisissez un profil, onglet **GRC Manager** : la ligne
   **Lire les résultats nominatifs (formations)** a une case dans la colonne **Lecture**. Décochez-la
   pour les profils qui n'ont besoin que des taux agrégés (par exemple un manager ou un auditeur
   interne), puis enregistrez.
4. Avec un profil sans ce droit, la fiche d'une formation garde la liste des participants, leur
   statut et leur date (feuille d'émargement), mais plus leur note ni leur résultat ; un message
   l'indique au-dessus du tableau.

Chaque personne formée voit toujours ses propres résultats dans **Mes formations** (préférences) et
dans **Mon espace GRC**. À la mise à jour du plugin, les profils qui lisaient déjà les formations
ont reçu ce droit : rien ne change tant que vous ne le retirez pas.
