### Choisir les normes gérées par le plugin

Toutes les organisations n'ont pas besoin de toutes les normes : certaines ne pilotent que leur SMSI
(ISO/IEC 27001), d'autres y ajoutent le RGPD ou la qualité (ISO 9001). Le plugin ne montre que les
normes que vous activez.

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Général**, encadré **Normes actives**.
   Il est visible avec le droit de lire la configuration du plugin ; l'enregistrement demande le
   droit de la modifier.
2. Chaque norme a sa case, avec un badge **Active** ou **Inactive** : ISO/IEC 27001 (SMSI),
   ISO 9001 (qualité), ISO 14001 (environnement), ISO 45001 (santé et sécurité au travail), TAPA
   (sûreté de la chaîne logistique) et RGPD (protection des données personnelles).
3. Cochez les normes à gérer, puis cliquez sur **Enregistrer**. Gardez-en au moins une : sans
   aucune case cochée, rien n'est modifié et un message le signale.

Le réglage vaut pour toute l'installation. Désactiver une norme ne supprime aucune donnée : la
réactiver retrouve toutes ses fiches. Après une mise à jour, rien ne change : le SMSI reste actif,
et le RGPD aussi dès que son registre contient une fiche.

Quand le RGPD n'est pas actif, la rubrique **Vie privée (RGPD)** disparaît du menu, avec ses écrans
et ses onglets sur les autres fiches ; une ancienne adresse d'une de ses pages affiche un message
qui nomme la norme et indique où l'activer. Le droit **Protection des données personnelles** n'est
plus affiché dans l'onglet **GRC Manager** des profils, sans être modifié. Les autres personnes
voient le nouveau menu à leur prochaine connexion.

Sans ISO/IEC 27001 (ISO 9001 seule, par exemple), le cadrage et les approbations de la Déclaration
d'applicabilité ne sont plus proposés, la liste de démarrage ne demande plus de cadrer la SoA, et
les libellés propres au SMSI deviennent neutres : le droit commun s'appelle **Gouvernance, risques
et conformité**, la rubrique **Organisation du système de management**, la vue du tableau de bord
**Vue d'ensemble**. Les risques, mesures, audits, non-conformités et documents restent disponibles.
