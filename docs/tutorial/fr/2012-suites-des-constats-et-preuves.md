### Décider des suites d'un constat et garder la preuve des tests automatiques

Un test d'intrusion ou un scanner a trouvé un problème. Vous ne pouvez pas toujours le corriger tout de suite, et
parfois il n'existe pas. Dites-le dans GRC, avec la raison : personne n'aura à deviner plus tard.

1. Ouvrez la page des rapports de scanners et des tests d'intrusion
   (voir {{step:0625-tests-intrusion-analyses-applicatives}}) et trouvez le constat. Exemple fictif :
   « Version de TLS ancienne » sur `portail.example.test`.
2. Cliquez sur **Accepter le risque ou faux positif**, puis choisissez :
   - **Accepter le risque pour un temps** : écrivez la raison et la date de révision. GRC crée une dérogation. Une
     autre personne doit l'approuver ; d'ici là, le constat reste à traiter ;
   - **Faux positif** : écrivez pourquoi la vulnérabilité n'existe pas. Le constat quitte la liste des constats
     ouverts. Vous pourrez le rouvrir.
3. Pour suivre une correction, cliquez sur **Ouvrir une non-conformité**. Il n'y en a qu'une par constat, et sa fiche
   ramène au constat.
4. Après la correction, enregistrez un contre-test. Tous les contre-tests restent visibles sous le constat ; le plus
   récent décide s'il est clos.

Un risque accepté reste compté dans les constats ouverts. Quand la date de révision est passée, le constat est de
nouveau à traiter.

**Les tests automatiques comme preuve.** Sur une mesure, onglet **Tests automatiques**
(voir {{step:0833-tests-automatiques-mesures}}), cliquez sur **Ajouter l'historique aux preuves**. Un PDF des douze
derniers mois rejoint les documents de la mesure et le dossier de preuves. GRC peut aussi proposer un test
d'efficacité d'après cet historique : relisez-le, puis enregistrez-le. Rien n'est enregistré sans votre clic.

Pour être prévenu quand un test réussit de nouveau, activez la notification « Test automatique d'une mesure revenu au
vert » dans Configuration > Notifications. Elle est désactivée au départ.
