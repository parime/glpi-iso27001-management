### Voir l'activité d'un compte

**GRC & Conformité > Accès et comptes > Comptes > Activité d'un compte** montre ce qu'un compte a fait dans GLPI
sur une période, à partir des traces que GLPI garde déjà : éléments créés, modifiés, mis à la
corbeille ou liés (historique de chaque élément), connexions réussies, échouées ou refusées et prises
d'identité (journal des événements), documents téléchargés. Utile pour un incident de sécurité, un
compte compromis, un départ conflictuel, ou pour montrer que la journalisation fonctionne (mesures
A.8.15 et A.5.28).

1. Choisissez le compte et la période (les 30 derniers jours par défaut), au besoin un type d'élément
   ou un type d'action, puis cliquez sur **Voir l'activité**.
2. Seuls les éléments que vous pouvez lire sont détaillés ; les autres sont comptés sans être nommés.
   Une action faite sous une identité prise est signalée par un badge.
3. **Exporter (CSV)** ou **Exporter (PDF)** ; ou choisissez un incident ouvert et cliquez sur
   **Joindre à l'incident** : le CSV et le PDF (qui porte l'empreinte du CSV) sont scellés dans
   l'onglet « Intégrité et preuves » de l'incident.

L'écran est réservé au droit des registres sensibles avec la lecture des utilisateurs ; les connexions
exigent en plus le droit de lire les journaux de GLPI. Chaque consultation et chaque export est inscrit
au journal d'audit de sécurité.

GLPI ne note pas l'ouverture d'un document. Pour la noter, activez **Noter les téléchargements de tous
les documents** dans la configuration du plugin (onglet **Personnes et politiques**) : durée de
conservation (180 jours par défaut, 3 ans au plus) et comptes techniques exclus (agent d'inventaire,
collecteur). Ce sont des données personnelles : inscrivez ce traitement au registre des traitements et
informez les utilisateurs. Les téléchargements des documents restreints du plugin sont toujours notés.
