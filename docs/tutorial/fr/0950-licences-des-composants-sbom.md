### Vérifier les licences des composants de vos produits (mesure A.5.32)

Un SBOM indique la licence de chaque composant (voir étape {{step:0472-sbom-and-vex-of-your-products}}).
GRC compare ces licences aux règles de votre organisation : une licence est autorisée, à examiner ou
interdite. Il faut le droit de modifier la configuration du plugin pour écrire les règles, et le
droit de modifier la rubrique Sécurité du parc pour rattacher une dérogation.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, cadre **Licences des composants
   des SBOM**.
2. **Licences sans règle** : gardez « À examiner » (recommandé). Une licence que vous n'avez pas
   encore classée n'est ainsi jamais considérée comme autorisée.
3. **Ajouter des licences** : tapez les identifiants SPDX séparés par des virgules (par exemple
   `MIT, Apache-2.0, BSD-3-Clause`), choisissez **Autorisée**, puis **Ajouter**. La liste proposée
   pendant la saisie est la liste officielle SPDX ; un identifiant inconnu est refusé avec un message.
   Vous pouvez aussi écrire une licence avec son exception (`GPL-2.0-only WITH
   Classpath-exception-2.0`) ou une licence propre à votre organisation (`LicenseRef-...`).
4. **Appliquer une famille de copyleft** : choisissez par exemple « Copyleft réseau » et
   **Interdite**, puis **Appliquer**. Une règle est créée pour chaque licence de la famille (AGPL,
   EUPL, OSL...) ; vous pouvez ensuite retirer chacune d'elles avec sa croix.
5. Ouvrez une application qui a un SBOM (Parc > Applications), onglet **SBOM et VEX**. L'en-tête de
   chaque version montre les licences interdites (badge rouge) et à examiner (badge orange). Le
   tableau **Licences des composants** liste les composants à traiter, avec la licence en cause.
   Dans la liste complète des composants, la colonne **Règle de licence** donne le statut de chacun.
6. Pour accepter un composant malgré tout, créez une dérogation (GRC > Risques > Dérogations), puis
   revenez dans l'onglet : choisissez la dérogation, la version concernée (ou toutes les versions)
   et cliquez sur le bouton de rattachement. Tant que la dérogation est en cours, le composant
   apparaît « Couverte par une dérogation » (badge bleu).
7. Sur la fiche de la mesure A.5.32 et sur la page du registre du développement sécurisé, l'encadré
   **Licences des composants des SBOM** compte les licences interdites, à examiner et autorisées de
   la dernière version de chaque produit.

Règles de lecture : avec `A AND B`, les deux licences s'appliquent et la règle la plus stricte
l'emporte ; avec `A OR B`, vous pouvez choisir, la règle la plus favorable l'emporte. Tout est
calculé dans GLPI, rien n'est envoyé à l'extérieur.

Avec le plugin Inventaire Docker (0.34.0 ou plus récent), le champ **Preuves de l'inventaire Docker** de
la même mesure ajoute les licences des images déployées : part des services dont le SBOM est connu,
services avec une licence surveillée ou inconnue, et leur liste. Un service sans SBOM n'est pas compté
comme conforme. La liste des licences à surveiller se règle dans Inventaire Docker ; elle est distincte
des règles de licence de GRC.
