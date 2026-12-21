### Relier les menaces sur l'IA (MITRE ATLAS) à vos risques

MITRE ATLAS recense les tactiques et techniques employées contre les systèmes d'intelligence
artificielle (injection d'instructions, empoisonnement des données d'entraînement, vol de modèle...)
et les mesures d'atténuation qui les contrent. Le catalogue est désactivé par défaut.

1. Dans **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, ouvrez la famille
   **Catalogues de mesures**, cochez **MITRE ATLAS** puis enregistrez.
2. Ouvrez **GRC > Risques > Catalogue de risques types** et choisissez la vue **Menaces sur l'IA
   (MITRE ATLAS)**. Dépliez une tactique, puis une technique : sa description, ses plateformes, sa
   maturité selon MITRE et ses atténuations s'affichent. Le champ **Filtrer** retrouve une technique
   par identifiant ou mot-clé (`AML.T0051`, `prompt`...). Le tableau du bas donne, pour chaque
   atténuation, les mesures de l'Annexe A correspondantes, avec la raison.
3. Sur la fiche d'un risque qui concerne un système d'IA, onglet **MITRE ATLAS**, choisissez une
   technique dans la liste (ou saisissez son identifiant), ajoutez au besoin un commentaire, puis
   cliquez sur **Relier**. L'onglet montre les atténuations publiées par MITRE et, en bas, les mesures
   de l'Annexe A suggérées : un clic ouvre leur fiche dans **Mesures de sécurité (SoA)**, une coche marque
   celles déjà reliées au risque.

Les techniques et les atténuations viennent telles quelles des données officielles de MITRE (licence
Apache 2.0, version et date en bas de page). La correspondance avec l'Annexe A est indicative,
proposée par le projet : relisez-la selon votre contexte. Décocher le catalogue le masque partout
sans supprimer les rattachements.
