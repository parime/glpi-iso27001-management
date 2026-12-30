### Prévenir la personne concernée par une fuite de données

Quand une adresse professionnelle apparaît dans une fuite, le RSSI et le DPO sont prévenus (étape
{{step:0624-surveiller-fuites-xposedornot}}). GRC Manager peut aussi écrire à la personne elle-même
(mesures A.5.7 et A.5.17). Ce message est **désactivé par défaut**.

1. Si la surveillance vient d'être mise en place, laissez-la d'abord parcourir tous vos utilisateurs :
   sinon chacun recevra un message pour ses fuites anciennes, qui sont nouvelles pour le registre.
2. Ouvrez **Configuration > Notifications > Notifications**, puis « GRC Manager - Fuite de données :
   message à la personne concernée », et passez **Actif** à Oui. Les expositions déjà au registre ne
   sont pas envoyées.
3. À chaque passage, une personne reçoit **un seul message**, dans sa langue, pour toutes ses nouvelles
   expositions : la fuite, le site, la date, les types de données et ce qu'elle doit faire. Une
   exposition n'est jamais envoyée deux fois.
4. Pour prévenir quelqu'un d'une exposition existante, ouvrez **GRC > Personnel et sensibilisation >
   Expositions à des fuites de données**, cochez les lignes, puis **Actions > Prévenir l'utilisateur**.
5. La colonne et le champ **Utilisateur prévenu le** gardent la date d'envoi, comme preuve de
   traitement. Sans date, la fiche indique pourquoi : aucun utilisateur GLPI, aucune adresse, message
   non activé. À vous de joindre ces personnes autrement. La date est celle de la mise en file
   d'attente de GLPI ; un échec de votre serveur de messagerie se voit dans **Administration > File
   d'attente des notifications**.

Pour adapter le texte, modifiez le modèle du même nom. Les balises `##breachexposure.subject##`,
`##breachexposure.intro##` et `##breachexposure.advice##` donnent un texte prêt à l'emploi et traduit ;
remplacez-les par les vôtres si besoin (numéro interne, adresse de signalement). Pour distinguer les
deux cas :

```
##IFbreachexposure.passwords=Yes## Changez vos mots de passe. ##ENDIFbreachexposure.passwords##
##ELSEbreachexposure.passwords## Restez vigilant. ##ENDELSEbreachexposure.passwords##
```

La liste des expositions se place entre `##FOREACHexposures##` et `##ENDFOREACHexposures##`, avec
`##exposure.breach##`, `##exposure.site##`, `##exposure.date##`, `##exposure.data##` et
`##exposure.passwords##`. Seule la personne concernée reçoit ce message, même si d'autres destinataires
sont ajoutés à la notification.

Dans la notification du RSSI, la balise `##breachexposure.unreached##` donne le nombre de nouvelles
expositions dont l'utilisateur n'a pas pu être prévenu.
