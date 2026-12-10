### Faire proposer le risque résiduel d'après les mesures et le plan de traitement (exigences 6.1.3 et 8.3)

Le risque résiduel est souvent noté une fois, puis oublié alors que les mesures progressent ou
échouent à leurs tests. Le plugin propose une cotation résiduelle d'après l'état réel des mesures
liées au risque et de son plan de traitement. Ce n'est qu'une proposition : rien ne change sans
l'accord du propriétaire du risque.

1. Ouvrez un risque dont la probabilité et l'impact initiaux sont évalués, et liez-lui des mesures
   (fiche de la mesure, rubrique des risques liés) ou ajoutez des actions à son plan de traitement.
2. Sur la fiche du risque, sous la cotation, la ligne **Risque résiduel proposé** affiche le niveau
   proposé (badge de couleur), la probabilité et l'impact correspondants, et indique s'il
   **diffère** de la cotation résiduelle actuelle ou s'il y est **conforme**.
3. Cliquez sur **Voir l'explication**, ou ouvrez l'onglet **Risque résiduel proposé** : la
   **couverture du risque** (en %), la liste des mesures liées avec leur état de mise en œuvre,
   leur dernier test d'efficacité, leur maturité et leur **effet**, ainsi que l'avancement du plan
   de traitement. **Comment la proposition est-elle calculée ?** détaille la formule.
4. Si vous êtes le propriétaire du risque (ou, pour un risque sans propriétaire, une personne qui
   peut le modifier), cliquez sur **Accepter la cotation résiduelle proposée**. La probabilité et
   l'impact résiduels sont remplacés et l'historique du risque garde la trace du changement. Si la
   validation des modifications de cotation est active, la proposition part en validation comme
   toute autre modification.
5. Quand une mesure liée échoue à son test d'efficacité alors que le risque était jugé acceptable
   (accepté, ou dans l'appétence), une **alerte rouge** s'affiche sur la fiche du risque, un message
   prévient la personne qui enregistre le test, et la carte **Risques acceptables avec une mesure en
   échec** du tableau de bord les compte. Revoyez alors la cotation et la décision de traitement.
6. Réglages, dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Risque résiduel
   proposé** : affichage de la proposition et **baisse maximale de la probabilité** (2 crans par
   défaut), atteinte quand toutes les mesures sont pleinement efficaces et toutes les actions
   terminées.
