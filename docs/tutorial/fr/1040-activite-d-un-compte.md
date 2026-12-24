### Retracer l'activité d'un compte (enquête, audit de la journalisation)

Lors d'une enquête (incident de sécurité, compte compromis, départ conflictuel) ou d'un audit de la
journalisation (ISO/IEC 27001, mesures A.8.15 et A.5.28), **Assistance > Incidents de sécurité**,
onglet **Activité d'un compte**, montre ce qu'un compte a fait dans GLPI sur une période. La vue est
réservée au droit des registres sensibles ; chaque consultation est inscrite au journal d'audit de
sécurité.

1. Choisissez le **compte** et la **période** (30 jours par défaut, 366 jours au plus), puis, si
   besoin, un **type d'élément** ou une **action** (création, modification, suppression,
   connexions, prises d'identité, téléchargements de documents).
2. Lisez les trois parties : **Actions sur les éléments** (historique natif de GLPI),
   **Connexions et prises d'identité** (journal des événements de GLPI), **Téléchargements de
   documents**. Seules les lignes que vous avez le droit de lire sont détaillées : un élément d'une
   autre entité, ou un historique sans le droit GLPI **Historique** (ou **Journaux du système**
   pour les connexions), est compté sans être nommé.
3. Pour garder une preuve, choisissez l'incident de sécurité et cliquez sur **Joindre à
   l'incident** : l'extrait est figé en CSV et en PDF (avec l'empreinte SHA-256 du CSV), joint à
   l'incident et scellé dans son onglet **Intégrité et preuves**, lisible seulement par les
   lecteurs de l'incident.

GLPI ne note pas qui ouvre un document. Pour l'enquête, vous pouvez cocher **Noter le
téléchargement de tous les documents** dans **Configuration > Plugins > GRC Manager**, onglet
**Général**, bloc **Activité d'un compte : téléchargements de documents** (désactivé par défaut).
Réglez la durée de conservation (365 jours par défaut, 0 pour sans limite) et listez les comptes
techniques à ne pas noter (agent d'inventaire, collecteur de journaux). Ce sont des données
personnelles : inscrivez ce traitement dans votre registre des traitements et informez les
salariés.
