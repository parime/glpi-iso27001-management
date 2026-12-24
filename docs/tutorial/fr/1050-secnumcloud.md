### SecNumCloud (ANSSI) : exigences du prestataire cloud ou points à vérifier chez lui

SecNumCloud est le référentiel de qualification de l'ANSSI pour les prestataires de services cloud
(version 3.2 du 8 mars 2022). Il reprend la structure de l'Annexe A d'ISO 27001 et y ajoute des
exigences propres, dont la protection vis-à-vis du droit extra-européen. Le référentiel est
désactivé par défaut et n'est proposé que si la norme ISO 27001 est active
({{step:0870-normes-actives}}).

1. Dans la configuration du plugin, onglet **Référentiels**, ouvrez la famille **Guides nationaux**,
   cochez **SecNumCloud** dans le bloc ANSSI, puis cliquez sur **Enregistrer**.
2. Plus bas dans le même onglet, le cadre **SecNumCloud : votre rôle** apparaît. Choisissez
   **Prestataire cloud** si vous fournissez un service cloud et visez la qualification (ou vous en
   inspirez), ou **Client d'un prestataire cloud** si vous hébergez vos données chez un prestataire,
   puis cliquez sur **Enregistrer**.
3. Ouvrez la page **Référentiels** :
   - en vue prestataire, la carte liste les sections 5.1 à 19.6 par chapitre, résumées avec les
     lettres du texte (« (a à e) ») ;
   - en vue client, elle liste les points à vérifier (qualification, convention de service,
     localisation, droit extra-européen, réversibilité, fin de contrat...), chacun suivi de son
     fondement dans le texte (« Fondement : 19.6 a), 19.6 b)... » ; « A2 » désigne l'annexe 2, les
     recommandations de l'ANSSI aux clients).
   Un badge rouge **Droit extra-européen** repère les exigences qui distinguent SecNumCloud
   d'ISO 27001. Le lien **Choisir la vue** ramène au réglage.
4. Sur la fiche d'une mesure de l'Annexe A, un badge (« SecNumCloud 19.6 », « SecNumCloud A2.b »)
   montre ce qu'elle couvre dans la vue choisie ; l'état de chaque exigence se déduit des mesures
   reliées, dans l'évaluation par référentiel et le taux par référentiel du tableau de bord.

Le document de l'ANSSI est public mais n'indique pas de licence : le plugin ne reprend que les
numéros de section et les lettres, avec ses propres résumés. Seul le référentiel publié sur
cyber.gouv.fr fait foi. La correspondance avec l'Annexe A est indicative : revoyez-la avec votre
auditeur.

#### Suivre la qualification de vos prestataires cloud

Côté client, notez pour chaque prestataire cloud s'il est qualifié et jusqu'à quand :

1. Ouvrez la fiche du fournisseur, onglet **Sécurité**. Le cadre **Qualification SecNumCloud**
   n'apparaît que si le référentiel SecNumCloud est activé.
2. Cochez **Prestataire qualifié SecNumCloud**, saisissez la **Fin de la qualification** et le
   **Service qualifié** (nom de l'offre), puis cliquez sur **Enregistrer**. Vérifiez ces
   informations sur la liste des prestataires qualifiés publiée par l'ANSSI et dans la convention
   de service.
3. Un badge donne l'état : **Qualification valide**, **Qualification bientôt échue** (moins de
   90 jours), **Qualification échue** ou **Qualifié, date de fin manquante**.
4. La tâche automatique **secnumcloudexpiry** (une fois par jour) ouvre un ticket dans l'entité du
   fournisseur 90 jours avant la date de fin, ou dès qu'elle est passée. Le lien **Ouvrir le ticket
   d'alerte** du cadre y mène. Après renouvellement, mettez à jour la date de fin : l'alerte est
   réarmée pour la prochaine échéance.
