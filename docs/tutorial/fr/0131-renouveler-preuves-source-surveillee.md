### Renouveler une preuve depuis un dossier ou SharePoint

Une preuve produite régulièrement (rapport de sauvegarde, revue des journaux, certificat renouvelé)
peut suivre l'endroit où elle est déposée. Un administrateur règle d'abord, dans **Configuration >
Plugins > GRC Manager**, onglet **Connecteurs**, le bloc **Preuves : sources surveillées** : le dossier
des preuves (sous le dossier des fichiers de GLPI) et, s'il le souhaite, les bibliothèques
SharePoint autorisées, une par ligne (`https://exemple.sharepoint.com/sites/Qualite | Documents`),
lues par la connexion Microsoft Entra ID déjà configurée.

Dans l'onglet **Validités des preuves** de l'élément, enregistrez d'abord une validité, puis, dans
**Renouvellement depuis une source surveillée**, choisissez la source (sous-dossier du serveur ou
bibliothèque SharePoint) et la durée de validité, et enregistrez. **Vérifier maintenant** cherche un
fichier plus récent ; s'il y en a un, GRC propose une nouvelle date (date du fichier + durée).
**Importer le fichier et renouveler** copie ce fichier dans les documents de GLPI, le rattache à
l'élément, puis applique la date ; l'ancien document reste en place. **Renouveler la validité** applique
la date sans copier le fichier, **Ignorer ce fichier** l'écarte : tout est inscrit au journal d'audit. Rien ne change sans ce clic, et rien n'est écrit dans le dossier ni dans SharePoint.
L'action automatique quotidienne `evidencesourcewatch`, désactivée par défaut, fait la même
vérification chaque jour.

Pour prévenir par courriel la personne responsable du renouvellement, activez la notification
« Renouvellement de preuve proposé » dans **Configuration > Notifications** (désactivée au départ).
