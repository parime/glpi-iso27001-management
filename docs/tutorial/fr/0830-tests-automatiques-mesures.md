### Surveiller une mesure chaque jour avec un test automatique (clause 9.1, A.5.36)

Un test d'efficacité ponctuel prouve qu'une mesure fonctionnait le jour du test. Un test automatique
la surveille tous les jours et garde la preuve de cette surveillance. Il ne crée pas de nouveau
calcul : il lit un indicateur de risque (KRI) que GRC relève déjà, à partir d'une recherche
enregistrée de GLPI, d'une donnée d'un connecteur ou de valeurs saisies.

1. Préparez l'indicateur dans **Indicateurs de risque (KRI)** (rubrique des risques du menu GRC), par exemple « Portables
   non chiffrés » (source automatique) ou un KRI tiré d'une recherche enregistrée (étape
   {{step:0670-kri-recherches-rapport-comite}}), avec ses seuils orange et rouge.
2. Ouvrez la mesure (**GRC > Mesures de sécurité (SoA)**, par exemple A.8.24), onglet
   **Tests automatiques**.
3. Dans **Ajouter un test automatique**, décrivez ce que le test vérifie (« Chaque portable est
   chiffré »), choisissez l'**Indicateur lu** et la condition **Le test échoue quand** : indicateur au
   rouge, à l'orange ou au rouge, ou valeur qui atteint un **Seuil du test** propre. Cliquez sur
   **Ajouter le test** : un premier résultat est calculé tout de suite.
4. Chaque jour, l'action automatique **controlautotest** relève l'indicateur puis enregistre le
   résultat, **Réussi** ou **En échec**. Le tableau **Historique (preuve de surveillance)** montre
   chaque relevé avec sa valeur et la condition appliquée ce jour-là : c'est la preuve à présenter à
   l'auditeur.
5. En cas d'échec, le responsable du plan de test (onglet **Tests d'efficacité**) reçoit la
   notification « Test automatique d'une mesure en échec ». S'il échoue encore après 7 jours, le
   groupe RSSI est prévenu aussi. Réglez ce délai dans **Configuration > Plugins > GRC Manager**,
   onglet **Mesures, audits et preuves**, cadre **Tests automatiques des mesures** (0 : jamais).
6. Rien n'est corrigé automatiquement : sur un test en échec, cliquez sur **Créer un ticket** ou sur
   **Ouvrir une non-conformité (action corrective)**. La non-conformité porte la référence de la
   mesure et apparaît dans l'onglet **Ce qui bloque cette mesure**.

Seules les personnes qui peuvent voir l'indicateur voient sa valeur ; les autres lecteurs de la
mesure voient seulement **Réussi** ou **En échec**. Pour garder l'historique d'un test dont vous
n'avez plus besoin, désactivez-le (**Modifier le test**, case **Actif**) plutôt que de le supprimer.
