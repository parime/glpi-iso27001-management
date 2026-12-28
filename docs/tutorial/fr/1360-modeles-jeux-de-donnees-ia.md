### Documenter les modèles et les jeux de données d'un système d'IA

Un système d'IA repose sur un modèle et sur des données. GRC garde leur provenance, leurs versions et la preuve
qu'ils ont été contrôlés. Un même modèle ou jeu de données peut servir à plusieurs systèmes : vous ne le
décrivez qu'une fois.

1. Ouvrez GRC > **Réglementations** > **Intelligence artificielle** > **Modèles d'IA**, puis **Ajouter un
   modèle**. Exemple fictif : « Assistant de rédaction », acheté auprès d'un fournisseur, licence « contrat
   commercial ». Joignez ses documents dans l'onglet **Documents**.
2. Dans l'onglet **Versions et validations**, ajoutez la version utilisée et sa date de mise en production.
3. Ouvrez **Enregistrer une vérification ou une validation**. Une **vérification** compare le modèle à ce qui
   était demandé ; une **validation** dit s'il convient à l'usage prévu. Écrivez les critères réellement
   vérifiés, choisissez le résultat et la preuve. Des réserves ou un résultat défavorable s'expliquent.
4. Relisez avant d'enregistrer : le résultat est à votre nom et **ne se modifie plus**. Pour le corriger,
   enregistrez-en un nouveau : le plus récent compte. Une version ainsi contrôlée, et son modèle, ne se
   suppriment plus : donnez-lui une date de fin d'utilisation.
5. Dans **Jeux de données d'IA**, ajoutez chaque jeu de données : provenance, données personnelles ou non,
   contrôles de qualité et recherches de biais, avec leur date. S'il contient des données personnelles, liez-le
   au registre des traitements : la base légale est lue dans ce traitement.
6. Ouvrez le système d'IA (voir {{step:0722-registre-systemes-ia}}). Sous la fiche, le cadre **Modèles et jeux
   de données d'IA** permet de relier le modèle avec sa version, et les jeux de données avec leur usage.

Le haut de chaque page liste ce qui reste à faire. Les contrôles de cohérence signalent les systèmes approuvés
sans version de modèle validée et les données personnelles sans traitement lié. Un modèle ou un jeu de données
que vous n'avez pas le droit de lire n'est pas nommé : GRC dit seulement que d'autres éléments sont liés.

Vos propres origines et usages de jeux de données s'ajoutent dans Configuration > Plugins > GRC Manager.
