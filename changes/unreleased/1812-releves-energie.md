### Added

- **Relevés de consommation d'énergie** (issue #1812, lot 3), nouvelle page de la rubrique
  « Énergie (ISO 50001) » (collecte des données énergétiques, exigences 6.6 et 9.1.1) : période,
  énergie, quantité et unité, équivalent en kWh (calculé pour les kWh, MWh, GWh, Wh et GJ, repris de
  la facture pour les m3, litres ou kg), usage énergétique, lieu de GLPI et élément du parc (serveur,
  baie, PDU...). Saisie à la main depuis la liste ou la fiche d'un usage (**Saisir un relevé de
  consommation**), ou **import d'un fichier CSV** (en-têtes français ou anglais, simulation d'abord,
  sans doublon, noms inconnus signalés par ligne). Aucun connecteur payant.
- Compteurs de la liste : kWh et TJ des 12 derniers mois, usages significatifs sans relevé, dernier
  jour relevé ; consommation relevée affichée sur la fiche de l'usage et à côté du rappel de la
  directive (UE) 2023/1791 sur la page des exigences ; nouvelle carte du tableau de bord « Usages
  énergétiques significatifs sans relevé depuis 12 mois ».
