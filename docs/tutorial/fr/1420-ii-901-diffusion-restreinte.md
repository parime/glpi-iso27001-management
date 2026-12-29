### Suivre les règles de l'II 901 (systèmes sensibles et Diffusion Restreinte)

L'instruction interministérielle n° 901 fixe les règles des systèmes qui traitent des informations
sensibles, dont celles marquées Diffusion Restreinte. Le plugin suit vos réponses, système par système.

**Attention : ne saisissez et ne joignez aucune information Diffusion Restreinte dans GLPI, sauf si votre
instance GLPI est elle-même homologuée pour cela.** Décrivez la mesure en termes généraux et notez la
référence du document gardé sur le système homologué.

1. Dans la configuration du plugin, onglet **Référentiels**, famille **Guides nationaux**, bloc **ANSSI** :
   cochez **II 901 (Diffusion Restreinte)** et cliquez sur **Enregistrer**.
2. Un système suivi est un dossier d'homologation. S'il n'existe pas encore, créez-le :
   {{step:0760-homologation-securite}}.
3. Ouvrez **Réglementations > Guides nationaux > Règles II 901**. Choisissez le dossier, puis le profil du
   système : il dit quelles parties du texte s'appliquent. Cliquez sur **Suivre ce système**.
4. Dépliez un thème, choisissez l'état de chaque règle, puis cliquez sur **Enregistrer toutes les règles**.
5. Cliquez sur le code d'une règle pour nommer un responsable, fixer une échéance, justifier une exclusion
   ou joindre une preuve qui n'est pas Diffusion Restreinte.

Exemple fictif : pour le dossier « Homologation du portail des études », profil Diffusion Restreinte hors
État, 196 lignes apparaissent.

Une administration de l'État applique aussi la PSSIE, un autre texte que cet écran ne couvre pas. Le taux
affiché ne vaut ni conformité ni homologation : la décision revient à l'autorité d'homologation, dans son
dossier. Les correspondances avec les autres référentiels sont indicatives.
