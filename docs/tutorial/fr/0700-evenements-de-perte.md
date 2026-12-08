### Fonder la cotation des risques sur l'historique des pertes (exigence 6.1.2)

La base des événements de perte garde les faits : pertes, quasi-accidents et gains, reliés aux
risques du registre et aux tickets, problèmes, changements et incidents de sécurité de GLPI. Les
trois dernières années suggèrent la probabilité et l'impact de chaque risque.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, carte **Critères de l'historique
   des pertes**, indiquez la borne haute de chaque niveau d'impact (par exemple Faible jusqu'à
   1 000, Moyen jusqu'à 10 000, Élevé jusqu'à 100 000 ; Critique au-delà). Les bornes de fréquence
   annuelle de la probabilité sont proposées par défaut et se modifient au même endroit.
2. Ouvrez Analyses de risques > Pertes financières > **Événements de perte** (ou l'onglet du même nom sur la fiche d'un
   risque) et cliquez sur **Ajouter** : ce qui s'est passé, la
   nature (perte, quasi-accident ou gain), la date, le montant, le risque concerné et, au choix, le
   ticket, le problème, le changement ou l'incident de sécurité qui le documente.
3. Un incident de sécurité résolu ou clos apparaît dans le cadre **Incidents de sécurité clos à
   reporter** : **Reporter** ouvre le formulaire déjà rempli (titre, date, risque, ticket et total
   des coûts saisis sur l'incident), à vérifier puis enregistrer. Le même bouton est dans l'onglet
   **Événements de perte** de l'incident.
4. Sur la fiche d'un risque, l'onglet **Événements de perte** compare la cotation actuelle
   (résiduelle si elle est évaluée) à celle que suggèrent les faits : fréquence annuelle des pertes
   et quasi-accidents, plus grande perte comparée aux critères d'impact économique. Un encadré rouge
   signale un risque sous-estimé ; rien n'est modifié automatiquement.
5. Le cadre **Risques sous-estimés d'après l'historique des pertes** de la page, et la carte du même
   nom du tableau de bord, listent les risques à revoir.
6. Le même onglet donne la **perte annuelle attendue** du risque : nombre de pertes réelles par an
   sur trois ans multiplié par la perte moyenne par événement (vide sans perte sur la période). La
   colonne du même nom du registre des risques se trie et se filtre (par exemple « >10000 »), et
   la carte **Perte annuelle attendue par catégorie de risque** du tableau de bord en fait le total.
