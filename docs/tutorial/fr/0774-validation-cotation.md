### Faire valider les modifications de cotation des risques (exigences 6.1.2 et 8.2)

Une cotation modifiée sans contrôle fausse le registre et l'appétence. Facultative, la validation de
la cotation fait passer chaque modification de probabilité ou d'impact d'un risque existant (initial
ou résiduel) par un ou plusieurs valideurs avant de l'appliquer, et garde l'historique complet.

1. Dans Configuration > Plugins > GRC Manager, onglet **Risques**, cadre **Validation des
   modifications de cotation**, cochez **Activer la validation des modifications de cotation**,
   choisissez le **Nombre d'étapes** (de 1 à 5) puis le **Groupe valideur** de chaque étape (par
   exemple le comité des risques, puis la direction). Enregistrez. Les membres de ces groupes
   doivent pouvoir lire le registre des risques.
2. Ouvrez un risque et changez sa probabilité ou son impact. Le champ **Motif de la modification de
   cotation**, sous la cotation, explique le changement aux valideurs. Enregistrez : les autres
   champs sont enregistrés tout de suite, la cotation reste celle en vigueur et un message indique
   que la modification attend validation. Il en va de même pour une modification en masse, l'import
   du registre en CSV ou l'API de GLPI ; la cotation d'un nouveau risque n'est pas concernée.
3. Les membres du groupe de la première étape la retrouvent dans **GRC > Mon espace** (« Modification
   de cotation de risque à valider ») et reçoivent une notification. L'onglet **Validation de la
   cotation** du risque montre la cotation avant et après, les niveaux de risque qui en découlent et
   l'avancement des étapes.
4. Le valideur clique sur **Valider cette étape**, ou sur **Refuser la modification** en donnant son
   motif (obligatoire). L'auteur de la demande ne peut jamais la valider, ni une même personne deux
   étapes. Un refus clôt la demande sans rien changer ; la validation de la dernière étape applique
   la cotation (niveau recalculé, appétence vérifiée, historique de GLPI tenu).
5. Tant qu'une demande est en attente, aucune autre modification de cotation du risque n'est
   acceptée ; son auteur, ou une personne qui peut modifier le risque, peut la **retirer**.
6. L'historique de l'onglet garde, pour chaque demande, qui l'a faite et quand, la cotation avant et
   après, le motif et la décision de chaque étape (qui, quand, commentaire). Le journal d'audit du
   plugin trace aussi les demandes et les décisions. Désactiver la validation annule les demandes
   encore en attente.
