### Générer le dossier de preuves automatiquement, prévenir la direction et exporter les plans

**Planifier le dossier de preuves.** GLPI peut préparer le dossier à votre place, à date régulière.

1. Dans la configuration du plugin, trouvez **Génération planifiée du dossier de preuves**
   (désactivée par défaut).
2. Sous **Planifier un périmètre**, activez **Générer automatiquement le dossier de preuves**, puis choisissez le périmètre, la
   fréquence et la **personne responsable**. Le dossier contient exactement ce que cette personne
   obtiendrait en cliquant elle-même sur **Générer le dossier de preuves** : elle doit donc avoir le
   droit de modifier les mesures dans cette entité.
3. Indiquez le nombre de **dossiers planifiés conservés**, puis **Enregistrer**. Les plus anciens sont
   supprimés. Un dossier généré à la main, ou rattaché à une fiche, n'est jamais supprimé.

Pour un autre site ou une autre entité, ouvrez **Planifier un autre périmètre** : chaque périmètre a sa
fréquence et sa personne responsable. **Retirer ce périmètre** arrête sa planification et garde ses
dossiers.

La page **Conformité > Dossier de preuves** affiche la dernière génération, la prochaine et, en cas
d'échec, la cause et la correction. La personne responsable et celle qui a réglé la planification
sont aussi prévenues par une notification GLPI. La génération est retentée chaque jour, sans jamais
créer deux dossiers pour la même période.

Pour être aussi prévenu quand un dossier est prêt, activez la notification « Dossier de preuves planifié
prêt » dans **Configuration > Notifications** (désactivée au départ). Seules les personnes qui peuvent
lire le dossier la reçoivent ; il n'est jamais joint au message.

La planification a besoin du planificateur du système (cron) : l'action automatique « evidencepack »
fonctionne en mode CLI seulement.

**Désigner la direction qui reçoit les rapports d'audit.**

1. Dans la configuration du plugin, à la suite des réglages du programme d'audit, choisissez les
   groupes ou les personnes de la **Direction destinataire des rapports d'audit**. La liste est vide
   au départ.
2. Dans l'onglet **Programme et indépendance** d'un audit interne, le destinataire de la remise se
   choisit alors parmi ces personnes.
3. Pour les prévenir par courriel, activez la notification « Rapport d'audit remis à la direction »
   dans **Configuration > Notifications**. Seules les personnes qui peuvent lire l'audit la
   reçoivent ; le rapport n'est pas joint.

**Choisir la date d'un audit à planifier.** Dans le programme d'audit, ouvrez **Planifier** sur une case
sans audit : la date proposée peut être changée, dans l'année de la case.

**Relier un constat à son processus.** Sur un constat, choisissez le **Processus audité** dans la
liste : le constat le suit même si le processus change de nom. Le champ **Nom du processus dans le
rapport** ne sert que si le rapport emploie un autre nom. Les constats déjà saisis sont reliés à la
mise à jour quand un seul processus porte leur nom ; les autres restent comme avant.

**Exporter en PDF.** Le plan d'échantillonnage de l'organisme de certification et la page **Mesures
bloquées** ont un bouton **Export PDF**, avec le cycle, le filtre et le tri affichés.
