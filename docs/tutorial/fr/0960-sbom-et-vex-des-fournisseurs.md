### Recevoir les SBOM et VEX de vos fournisseurs et les rapprocher de votre parc (mesures A.5.21 et A.8.8)

Les éditeurs et intégrateurs livrent de plus en plus la nomenclature logicielle (SBOM) de leurs
produits, et des documents VEX qui disent quelles vulnérabilités de leurs composants vous concernent
vraiment. GRC les range sur la fiche du fournisseur, avec le même onglet que pour vos propres
produits ({{step:0472-sbom-and-vex-of-your-products}}).

1. Ouvrez le fournisseur dans **Gestion > Fournisseurs**, onglet **SBOM et VEX**.
2. Dans **Importer un SBOM**, choisissez le fichier reçu : CycloneDX en JSON ou en XML, ou SPDX 2.3
   en JSON. Laissez **Version du produit** vide : elle est lue dans le fichier (sinon, saisissez-la).
   Le fichier est refusé s'il dépasse 10 Mo, s'il liste plus de 10 000 composants ou s'il s'agit
   d'un XML qui déclare des entités.
3. La carte du produit indique son **rapprochement avec le parc** :
   - **Rapproché du parc** : un seul logiciel correspond, par identifiant CPE (produits et alias
     de la veille du parc), par purl ou par nom. Le lien ouvre le logiciel, et un badge dit si la
     version est installée et sur combien de postes ;
   - **Ambigu** : plusieurs logiciels portent ce nom (par exemple dans deux entités) ; choisissez
     le bon dans la liste et cliquez sur **Rattacher à ce logiciel** ;
   - **Non trouvé dans le parc** : choisissez le logiciel dans la liste déroulante, ou laissez-le
     tel quel si vous n'utilisez pas encore ce produit.
4. Les **vulnérabilités connues des composants** sont celles que cite le fichier et celles que la
   veille du parc connaît pour ces composants et ces versions. Importez ensuite le document VEX du
   fournisseur dans **Importer un document VEX** (CycloneDX VEX, OpenVEX ou CSAF VEX) en choisissant
   le produit : le statut donné par le fournisseur (affecté, non affecté, corrigé, en cours
   d'analyse) s'affiche en face de chaque vulnérabilité, et les compteurs **affecté(s)** et **sans
   déclaration VEX** de la carte changent en conséquence.
5. Quand le fournisseur envoie une version corrigée de la même nomenclature, réimportez-la :
   elle **remplace** la précédente (même produit, même version), sans doublon. Un logiciel choisi
   à la main reste choisi. Les déclarations d'un document VEX importé à part, ou saisies dans
   l'onglet, sont **conservées** : l'analyse intégrée au SBOM ne les écrase pas. Entre deux
   documents VEX, c'est le plus récent selon la date écrite dans le document qui l'emporte, même
   s'il est importé avant l'autre.
6. L'onglet **Sécurité** du fournisseur affiche un badge **SBOM absent** tant qu'aucun fichier n'a
   été reçu, et la fiche de la mesure A.5.21 compte les fournisseurs qui ont envoyé un SBOM.
7. Les **règles de licence** réglées pour vos propres produits
   ({{step:0472-sbom-and-vex-of-your-products}}) s'appliquent aussi aux nomenclatures des
   fournisseurs : chaque carte affiche les licences interdites ou à examiner, et une dérogation peut
   couvrir un composant. La fiche de la mesure A.5.32 compte ces produits avec les vôtres.
