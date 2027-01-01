### Appliquer l'IT-Grundschutz du BSI à vos applications, processus et équipements

L'IT-Grundschutz est la méthode de l'office fédéral allemand de la sécurité informatique (BSI). Depuis
2026, ses exigences sont publiées en allemand, dans un catalogue OSCAL gratuit appelé Grundschutz++, sous la
licence CC BY-SA 4.0. Le plugin ne contient ni ne télécharge ce catalogue : vous l'importez vous-même.

**Importer le catalogue**

1. Téléchargez le fichier `Grundschutz++-resolved_catalog.json` dans la
   [bibliothèque du BSI](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek), dossier
   `control_layer/Grundschutz++`.
2. Importez-le comme expliqué dans {{step:0780-import-oscal}}. L'aperçu affiche **Catalogue du BSI
   (IT-Grundschutz)**, sa source et sa licence. L'obligation (MUSS, SOLLTE, KANN), le niveau de sécurité et les
   catégories d'objets de chaque exigence sont conservés.
3. Ouvrez le référentiel et cliquez sur **Activer**. L'écran **GRC & Conformité > Réglementations > Guides
   nationaux > IT-Grundschutz** apparaît alors.

Catalogue déjà importé avec une version antérieure du plugin ? Cliquez sur **Importer une nouvelle version**
et choisissez le même fichier : les niveaux et les catégories sont complétés, vos évaluations restent.

**Décrire vos objets cibles**

4. Cliquez sur **Créer l'objet cible de toute l'organisation** : il reçoit les exigences sans catégorie, qui
   portent sur l'organisation et la gestion de la sécurité.
5. Cliquez sur **Ajouter un objet cible** et nommez un élément important, ou un groupe d'éléments semblables :
   « Serveur de messagerie », « Postes bureautiques ». Dix postes identiques se vérifient une seule fois.
6. Cochez les catégories qui le décrivent, **et aussi les plus générales** : un serveur de messagerie est une
   application de messagerie (E-Mail), une application (Anwendungen) et un système (IT-Systeme). Le lien de la
   fiche ouvre la liste du BSI avec les catégories parentes.
7. Choisissez le **niveau de sécurité** : normal, ou élevé si une panne ou une fuite aurait de graves
   conséquences. Le niveau élevé ajoute des exigences et demande une analyse de risques.
8. Dans l'onglet **Éléments de GLPI**, rattachez les ordinateurs, logiciels, processus, lieux ou fournisseurs
   concernés. La fiche de chacun montre alors un onglet **Objets cibles IT-Grundschutz** qui ramène ici.

**Vérifier les exigences**

9. Dans l'onglet **Vérification**, cliquez sur le numéro d'une exigence pour lire son texte, puis donnez son
   statut, un responsable, une échéance, et la preuve (un document de GLPI). Pour **Non applicable**, la
   justification est obligatoire. Si une exigence attendue (SOLLTE) n'est pas tenue, expliquez pourquoi.
10. Pour aller plus vite, filtrez par module, cochez plusieurs exigences et utilisez **Appliquer aux exigences
    cochées** : seuls les champs remplis changent.
11. L'onglet **Analyse de risque** liste les exigences non tenues. **Créer le risque de cet objet** les reprend
    dans un nouveau risque du registre, à évaluer vous-même.
12. Pour un auditeur, **Export CSV** et **Export PDF**, en haut de l'onglet **Vérification**, reprennent toutes les
    exigences de l'objet, évaluées ou non, avec la source et la licence du catalogue. Gardez ces mentions si vous
    diffusez le fichier : les intitulés des exigences sont ceux du BSI.

La page des objets cibles donne le taux de conformité de chacun et le total ; la même valeur existe en carte
pour les tableaux de bord de GLPI. Conforme compte 1, partiellement conforme 0,5, non évaluée 0. Les exigences
non applicables sont écartées et une exigence facultative (KANN) ne compte qu'une fois évaluée. Ces
vérifications ne changent pas l'évaluation générale du référentiel. C'est une aide au suivi, pas une
certification.
