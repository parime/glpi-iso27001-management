### Consigner une communication de données à un tiers ou à une autorité

Une réquisition, une demande de l'administration fiscale, un fichier envoyé une fois à un partenaire : chaque
communication ponctuelle de données personnelles se consigne, même quand vous la refusez. Les destinataires
habituels restent dans le registre des traitements. Il faut le droit **Protection des données personnelles** ;
sans lui, rien n'apparaît, ni la fiche ni leur nombre.

1. Ouvrez **GRC > Vie privée (RGPD) > Communications de données** et cliquez sur **Ajouter**. Si la demande est
   arrivée par un ticket, ouvrez plutôt son onglet **Communications de données**, puis **Inscrire une
   communication de données** : l'intitulé et la date sont repris, le ticket n'est pas modifié.
2. Choisissez le type de destinataire : un fournisseur de GLPI, une autorité du registre des contacts officiels,
   ou un nom que vous saisissez. Le nom reste sur la fiche même si le fournisseur est supprimé.
3. Indiquez la référence et la date de la demande, puis le **fondement** tel que vous le lisez. Exemple
   fictif : « Réquisition n° 12-B, article cité dans le courrier ».
4. Reliez les traitements concernés et décrivez les données : leur nature, jamais les données elles-mêmes.
5. Une fois la demande examinée, saisissez la **décision**, la personne qui l'a prise et la date. Un refus ou
   une acceptation partielle demande un motif. Le plugin ne dit jamais si la communication est licite.
6. Après l'envoi, renseignez **Communiquées le** et le moyen de transmission. Joignez la demande dans l'onglet
   **Documents** : seuls les lecteurs du registre peuvent l'ouvrir.
7. Dites si les personnes sont informées, avec la date ou la raison de ne pas le faire : certaines demandes
   l'interdisent. Si vous traitez ces données pour un client, faites de même pour lui.

Les points qui manquent s'affichent en haut de la fiche. La liste se filtre et s'exporte en PDF ou en CSV ;
chaque export est tracé. La mesure A.5.34 montre l'état du registre, et la carte ISO/IEC 27701 des référentiels
y mène directement.

La durée de conservation se règle dans **Configuration > Plugins > GRC Manager**, cadre **Durée de
conservation du registre des communications de données**. Les fiches qui l'ont dépassée sont signalées
au-dessus de la liste : rien n'est supprimé sans vous.
