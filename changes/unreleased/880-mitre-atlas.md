### Added

- **Catalogue MITRE ATLAS des menaces sur les systèmes d'IA** (issue #880, ISO/IEC 42001 et
  ISO/IEC 27001 A.5.7) : vue **Menaces sur l'IA (MITRE ATLAS)** du catalogue de risques (GRC >
  Risques > Catalogue de risques types) avec les tactiques dans l'ordre de la matrice, les techniques
  et sous-techniques (description, plateformes, maturité, nombre de risques reliés), un filtre, et
  les mesures d'atténuation. Données officielles de MITRE ATLAS 2026.11 (27/11/2026), extraites du
  dépôt `mitre-atlas/atlas-data` par `tools/atlas_compact.py`, embarquées sans accès réseau.
- **Onglet MITRE ATLAS sur la fiche du risque** : rattachement d'une technique depuis la liste ou par
  identifiant (`AML.T0051`, `AML.T0051.000`) ou nom, commentaire, retrait ; pour chaque technique,
  les atténuations publiées par MITRE et, en bas, les mesures de l'Annexe A qu'elles suggèrent, avec
  un lien vers leur fiche (Mesures de sécurité (SoA)) et la marque de celles déjà reliées au risque. Mêmes
  droits que le risque.
- **Correspondance indicative atténuations ATLAS / Annexe A**, proposée par le projet (et non par
  MITRE) avec sa justification pour chacune des 44 atténuations, affichée comme telle.
- **Réglage** dans Configuration > Plugins > GRC Manager, onglet **Référentiels**, famille
  **Catalogues de mesures** : MITRE ATLAS, désactivé par défaut ; désactivé, rien n'en paraît et
  aucun rattachement n'est supprimé.
- **Licence** : MITRE ATLAS(TM), Copyright 2021-2026 MITRE, Apache License 2.0 ; texte de la licence
  et modifications apportées dans `resources/mitre-atlas-LICENSE.txt`, mention dans `NOTICE` et sous
  chaque écran qui montre ces données.
