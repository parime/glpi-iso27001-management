### Écrire la politique de sauvegarde par type d'actif et suivre les écarts (mesure A.8.13)

Un profil de sauvegarde écrit ce qui est attendu pour un type d'actif : par exemple, des serveurs
critiques sauvegardés toutes les 24 heures, avec un test de restauration tous les 6 mois. La page
de couverture des sauvegardes (voir étape {{step:0441-prove-important-assets-are-backed-up}}) montre ensuite
les actifs qui ne respectent pas leur profil. Il faut le droit de la rubrique Sécurité du parc et la
lecture des ordinateurs ; le droit de modifier la rubrique pour enregistrer les profils.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Profils de sauvegarde
   attendus par type d'actif**. Sur la page de couverture des sauvegardes, le bouton **Définir les
   profils** y mène aussi.
2. Dans **Ajouter un profil**, donnez un nom (par exemple « Serveurs critiques ») et choisissez les
   **actifs visés** : serveurs, postes de travail, matériels réseau ou tous les actifs concernés.
   Vous pouvez préciser un **type d'ordinateur** de GLPI (par exemple « Hyperviseur ») et cocher
   **Actifs critiques seulement**.
3. Partie **Vérifié par GLPI** : l'intervalle maximal entre deux sauvegardes réussies (en heures) et
   la fréquence attendue des tests de restauration (en mois, 0 si aucun test n'est attendu).
4. Partie **Déclaré** : rétention, nombre de copies, copie hors site, hors ligne ou immuable,
   chiffrement. GLPI ne peut pas les vérifier : ils apparaissent comme déclarés dans la preuve.
5. Enregistrez. Pour modifier un profil, changez ses champs ; pour le retirer, cochez **Supprimer ce
   profil**, puis enregistrez.
6. Sur la page **Couverture des sauvegardes**, le cadre **Profils de sauvegarde attendus** compte les
   actifs conformes, en écart et sans profil, puis liste les actifs en écart : sauvegarde moins
   fréquente que le profil, aucune sauvegarde réussie, test de restauration jamais fait, trop ancien
   ou en échec. Sous l'état de chaque actif, un badge vert « Conforme à son profil » ou ses écarts.
   Chaque actif suit le profil le plus précis qui le vise : type d'ordinateur, puis famille, puis
   actifs critiques seulement.
7. Les écarts ne changent ni l'état principal de l'actif, ni le taux de couverture, ni l'indicateur
   de risque « Actifs critiques sans sauvegarde récente (%) », qui dépendent toujours du RPO. Sur la
   fiche de la mesure A.8.13, le cadre **Profils de sauvegarde attendus** montre les profils et le
   nombre d'actifs en écart.
