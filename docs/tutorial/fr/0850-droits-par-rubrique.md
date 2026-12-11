### Donner à un profil l'accès à une seule rubrique : l'exemple des formations (clause 7.2)

Une personne chargée des formations et de la sensibilisation n'a pas à voir les risques, les audits
ni les mesures. Depuis cette version, la rubrique **Personnel et sensibilisation** a son propre
droit : un profil qui n'a que lui ne voit rien d'autre du plugin.

1. Ouvrez **Administration > Profils** et choisissez le profil à régler (ou créez-en un, interface
   standard).
2. Ouvrez l'onglet **GRC Manager**. Un encadré rappelle ce que chaque ligne ouvre :
   - **Gouvernance de la sécurité (SMSI)** : toutes les rubriques qui n'ont pas encore leur propre
     ligne, et les réglages du plugin ;
   - **Personnel et sensibilisation (formations, simulations d'hameçonnage, compétences, conformité
     du personnel)** : seulement cette rubrique ;
   - les autres lignes ajoutent l'accès à un registre sensible (risques, continuité, RGPD...) ou le
     droit de prendre une décision.
3. Pour un profil « formations » : cochez seulement la ligne **Personnel et sensibilisation**, en
   **Lecture** pour consulter, avec **Création**, **Modification**, **Mettre à la corbeille** et
   **Supprimer définitivement** pour gérer les sessions, les campagnes et les compétences. Laissez
   **Gouvernance de la sécurité (SMSI)** décochée.
4. Dans l'onglet **Administration** du même profil, donnez la lecture des **Utilisateurs** : la
   conformité de chaque personne et les compétences déclarées en ont besoin.
5. Enregistrez. Les personnes de ce profil voient dans le menu **GRC & Conformité** la seule rubrique
   **Personnel et sensibilisation** (formations, hameçonnage, compétences, conformité du personnel)
   et ses cartes du tableau de bord ; toute autre page du plugin leur est refusée.

Pour voir les notes et résultats de chaque participant, cochez aussi **Lire les résultats
nominatifs (formations)** ; sans elle, seuls les taux d'ensemble sont affichés.

Rien ne change à la mise à jour : chaque profil existant reçoit, pour la nouvelle ligne, les cases
qu'il avait pour **Gouvernance de la sécurité (SMSI)**, et garde donc exactement les mêmes accès.
Les autres rubriques recevront leur propre ligne dans les prochaines versions.
