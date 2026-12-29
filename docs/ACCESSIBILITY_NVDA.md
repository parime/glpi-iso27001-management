# Vérifier GRC Manager avec un lecteur d'écran (NVDA)

[English version](ACCESSIBILITY_NVDA.en.md)

Fiche à suivre par une personne, environ une heure. Aucun résultat n'est encore consigné : voir la
[déclaration d'accessibilité](ACCESSIBILITY.md).

## Préparer

- Windows, NVDA à jour (<https://www.nvaccess.org/>), Firefox ou Chrome, souris écartée.
- Une instance de test, avec un incident, un risque, une mesure, une demande de preuve à votre nom et
  une politique envoyée à votre approbation.
- Touches utiles : `Tab` et `Maj+Tab` (champ suivant, précédent), `H` (titre), `T` (tableau),
  `Ctrl+Alt+flèches` (cellules), `F` (champ), `B` (bouton), `Inser+F7` (liste des liens et titres),
  `Inser+Espace` (mode formulaire ou navigation).

## À vérifier sur chaque écran

1. Le titre de la page est lu, et la liste des titres suit l'ordre de l'écran.
2. Chaque champ annonce son libellé, et s'il est obligatoire.
3. Chaque bouton annonce ce qu'il fait, même s'il n'affiche qu'une icône.
4. Dans un tableau, l'en-tête de colonne est lu en changeant de cellule.
5. Le résultat d'une action (enregistré, refusé, erreur) est lu sans déplacer le curseur.
6. Le focus reste visible et ne se perd ni après un onglet, ni après une fenêtre.

## Les cinq parcours

| Parcours | Départ | Étapes | Attendu |
|---|---|---|---|
| 1. Déclarer un incident | Assistance > Incidents de sécurité | Ajouter, titre, description, classification, Ajouter | L'incident créé est annoncé ; ses onglets se lisent et s'ouvrent au clavier |
| 2. Coter un risque | Risques > registre, ouvrir une fiche | Probabilité, impact, Sauvegarder, puis onglets Trajectoire et Revues | Le niveau obtenu est lu avec son nom, pas seulement sa couleur ; les courbes ont une description |
| 3. Valider une mesure de la SoA | Mesures et SoA, ouvrir une mesure | Applicabilité, justification, état, Sauvegarder, puis approbation de la SoA | L'état et la justification sont lus ensemble |
| 4. Répondre à une demande de preuve | Mon espace, demandes de preuve | Ouvrir la demande, joindre un fichier, commenter, envoyer | Le fichier joint et l'envoi sont annoncés |
| 5. Approuver une politique | Mon espace, politiques à approuver | Lire la version, commenter, approuver ; refaire avec un refus sans commentaire | La décision est annoncée ; le refus sans commentaire donne une erreur lue |

## Noter le résultat

Pour chaque parcours : réussi, réussi avec gêne ou bloqué ; versions de NVDA, du navigateur, de GLPI et
du plugin ; pour chaque défaut, l'écran, ce que NVDA a lu et ce que vous attendiez. À publier dans
l'issue [#663](https://github.com/parime/glpi-iso27001-management/issues/663).

Déjà connus, dans le cœur de GLPI : champs de date sans libellé, éditeur de texte sans titre, ajout de
fichier sans libellé.
