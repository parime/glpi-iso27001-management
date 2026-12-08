### Partager une page de confiance avec vos clients (clause 4.2, A.5.14)

Vos clients posent souvent les mêmes questions : êtes-vous certifiés, quelles mesures appliquez-vous,
pouvons-nous lire votre politique ? La page de confiance leur répond sur une page servie par GLPI,
avec seulement ce que vous choisissez de montrer. Elle est désactivée tant qu'un administrateur ne
l'a pas ouverte.

1. Un administrateur ouvre **Configuration > Plugins > GRC Manager**, onglet **Général**, bloc
   **Page de confiance** : il coche **Servir la page de confiance**, indique l'**adresse publique de
   GLPI** (celle que vos clients atteignent), le **nom affiché** (par exemple celui de votre
   organisation) et la durée par défaut des liens d'accès, puis enregistre.
2. Ouvrez **GRC > Organisation du SMSI > Page de confiance**. Dans **Ajouter un élément**, ajoutez
   un certificat (organisme, date de fin de validité, fichier), le résumé de la déclaration
   d'applicabilité, une politique approuvée, une réponse validée de la bibliothèque des
   questionnaires ou un document.
3. Chaque élément est ajouté **non publié** et **réservé sous accord de confidentialité**. Choisissez
   **Rendre public** seulement pour ce que tout le monde peut lire, puis cliquez sur **Publier**.
4. Ouvrez l'adresse affichée en haut de la page dans une fenêtre de navigation privée : vous voyez la
   page comme un visiteur. Les éléments réservés n'y sont que nommés.
5. Quand un client a signé un accord de confidentialité, créez-lui un **lien d'accès** (destinataire,
   référence de l'accord, durée) et copiez le lien aussitôt : il n'est montré qu'une fois. Avec ce
   lien, il ouvre et télécharge les éléments réservés de votre entité.
6. Révoquez le lien quand il n'est plus utile. Le tableau **Consultations avec un lien d'accès**
   montre qui a ouvert la page et téléchargé quoi ; le journal d'audit sécurité garde aussi
   l'adresse IP.

Une politique qui n'est plus approuvée, une réponse retirée de la bibliothèque ou un certificat
expiré disparaît seul de la page : vous n'avez rien à retirer à la main.
