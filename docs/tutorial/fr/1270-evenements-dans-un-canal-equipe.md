### Envoyer les événements de GRC dans un canal d'équipe

GRC Manager peut prévenir un canal d'équipe, par exemple dans Microsoft Teams, quand un sujet demande une
action. Il envoie un e-mail à l'adresse du canal, par les notifications de GLPI.

**Pourquoi pas les webhooks de GLPI ?** GLPI a une liste fixe des types d'objets que ses webhooks
acceptent (tickets, ordinateurs...), et un plugin ne peut pas y ajouter les siens. Un incident de sécurité,
un risque ou une non-conformité de GRC Manager ne peut donc pas partir par un webhook de GLPI. Un webhook
de GLPI actif sur les suivis ou les solutions affiche même une erreur quand on en ajoute un à un incident :
l'élément est bien enregistré ({{step:0581-incidents-crisis-in-assistance}}).

Exemple avec Teams :

1. Dans Teams, ouvrez le menu du canal (**...**), puis **Obtenir l'adresse e-mail**, et copiez-la. Si
   l'entrée est absente, l'administrateur de Teams a désactivé les e-mails vers les canaux. Dans les
   réglages avancés de cette adresse, limitez si possible les expéditeurs au domaine de votre GLPI.
2. Dans GLPI, ouvrez **Configuration > Plugins > GRC Manager**, onglet **Général**, cadre **Canal
   d'équipe**, et collez l'adresse.
3. Choisissez l'**entité** dont les événements sont envoyés, avec ou sans ses sous-entités. Les politiques
   sont communes à toutes les entités : leurs approbations partent seulement si l'entité racine est choisie.
4. Cochez les **événements à envoyer**, puis **Enregistrer**. Pour tout arrêter, videz l'adresse.

| Événement | Quand il part |
|---|---|
| Incident de sécurité qualifié | L'incident quitte l'état « Nouveau » pour être pris en charge, une seule fois |
| Risque au-dessus de l'appétence | Le risque dépasse l'appétence de sa catégorie |
| Indicateur de risque (KRI) en alerte | L'indicateur atteint le niveau d'alerte réglé |
| Preuve à renouveler | La date de validité d'une preuve approche |
| Non-conformité ouverte | Création, réouverture, ou observation devenue non-conformité |
| Approbation demandée | Une version de la déclaration d'applicabilité ou d'une politique attend une décision |

Le message contient l'événement, le type, l'identifiant, le niveau ou l'état et le lien, jamais la
description ni un nom de personne. Tous les membres du canal le lisent, même sans compte GLPI ; pour lire
la fiche, il faut se connecter à GLPI, avec ses propres droits.

Le **titre** n'est pas envoyé par défaut, car c'est un texte libre qui peut nommer une personne ou une
faiblesse. Vous pouvez l'ajouter dans le même cadre. Le titre d'un risque reste masqué tant que les e-mails
des registres sensibles sont sans détail, et celui d'une non-conformité rattachée à une norme n'est jamais
envoyé.

Ne partent jamais vers le canal : les incidents avec violation de données personnelles ou liés à un
signalement d'alerte, les copies de ces incidents, les exercices, les indicateurs tirés d'une recherche enregistrée, et tout ce qui vient
des registres des données personnelles, des violations, des signalements et des demandes d'autorités.

Une baisse de l'appétence peut faire dépasser plusieurs risques d'un coup : le canal reçoit alors un message
par risque. Chaque changement de ces réglages est inscrit au journal d'audit.
