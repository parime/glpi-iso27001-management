### Relever les consommations d'énergie

La page **Relevés de consommation d'énergie** de la rubrique **Énergie (ISO 50001)** garde l'énergie
réellement consommée, période par période. Elle sert à mesurer les indicateurs et à situer
l'organisme par rapport aux seuils de la directive européenne.

1. Depuis la fiche d'un usage énergétique, **Saisir un relevé de consommation** ouvre un relevé déjà
   rattaché à l'usage, avec son énergie et son lieu. Indiquez le début et la fin de la période (un an
   au plus), la quantité et son unité.
2. Pour les kWh, MWh, GWh, Wh et GJ, l'équivalent en kWh est calculé. Pour les m3 de gaz, les litres
   de fioul ou les kg de granulés, recopiez les kWh indiqués sur la facture du fournisseur : le
   plugin ne devine pas le pouvoir calorifique.
3. Rattachez au besoin le relevé à un élément du parc GLPI, par exemple la PDU ou la baie de la
   salle serveurs dont le compteur donne la valeur.
4. Pour plusieurs factures, cliquez sur **Importer un fichier CSV** : colonnes debut, fin, quantite
   et unite obligatoires, energie, kwh, usage, lieu, materiel et commentaire facultatives. Laissez
   **Simulation** cochée pour vérifier le résultat, puis décochez-la et analysez de nouveau le
   fichier. Un relevé déjà présent n'est pas recréé ; un usage, un lieu ou un matériel inconnu est
   signalé avec son numéro de ligne.
5. En haut de la liste, les compteurs donnent les kWh et les TJ des 12 derniers mois, le dernier jour
   relevé et les usages significatifs sans relevé récent. La page **Exigences d'ISO 50001** reprend
   la consommation relevée à côté du rappel de la directive.

La carte **Usages énergétiques significatifs sans relevé depuis 12 mois** peut être ajoutée au
tableau de bord.
