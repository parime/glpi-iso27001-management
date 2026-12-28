### Rédiger et faire approuver le périmètre du SMSI (exigence 4.3)

Le périmètre du SMSI dit ce que couvre le système de management, ce qu'il laisse de côté et
pourquoi, et comment il se relie à ce qui reste en dehors. C'est une information documentée
obligatoire : la direction l'approuve et il est revu au moins une fois par an.

1. Choisissez l'entité en haut de GLPI, puis ouvrez **GRC & Conformité > Organisation du SMSI >
   Exigences et périmètre > Périmètre du SMSI**. Le bandeau indique si le périmètre est
   **approuvé**, **modifié** depuis la version approuvée ou **jamais approuvé**, et ce qui manque
   encore.
2. Dans **Déclaration de périmètre**, rédigez un résumé du périmètre, puis ses limites
   organisationnelles, physiques (sites) et techniques. Les exemples grisés dans les champs montrent
   ce qui est attendu. Cliquez sur **Sauvegarder**.
3. Dans **Inclus dans le périmètre**, ajoutez ce que couvre le SMSI : choisissez un objet GLPI
   (entité, lieu, processus métier, applicatif, groupe, fournisseur) ou décrivez l'élément dans le
   champ texte.
4. Dans **Exclus du périmètre**, ajoutez ce qui est volontairement laissé de côté, chaque fois avec
   sa **justification**. Dans **Interface ou dépendance**, ajoutez les fournisseurs, la maison mère
   ou les services externes avec lesquels le SMSI échange, et la **nature de l'échange**.
5. **Contrôles de cohérence** liste les fournisseurs au risque élevé ou critique absents des
   interfaces, et les processus métier exclus qui portent encore des risques du registre.
6. Cliquez sur **Brouillon (PDF)** pour relire le document, puis, dans **Faire approuver le
   périmètre par la direction**, indiquez le motif (par exemple « Première version »), choisissez
   les approbateurs et cliquez sur **Figer et envoyer pour approbation**. Vous ne pouvez pas
   approuver votre propre demande.
7. Chaque approbateur voit **Périmètre du SMSI à approuver** dans **Mon espace GRC**, même sans
   droit sur le plugin, lit le PDF figé et l'approuve ou le refuse. L'**historique des révisions**
   garde chaque version avec son empreinte SHA-256 ; le PDF approuvé est le document à présenter.
8. L'exigence **4.3** des exigences du SMSI renvoie vers cette page et montre l'état du périmètre.
   La fréquence de revue et les approbateurs proposés par défaut se règlent dans **Configuration >
   Plugins > GRC Manager > Personnes et politiques**.
