### Added

- **SBOM et VEX reçus des fournisseurs** (issue #1443, mesures A.5.19 à A.5.22 et A.8.8). La fiche
  d'un fournisseur GLPI a désormais l'onglet **SBOM et VEX**, le même que celui des applications
  (#869) : on y importe la nomenclature logicielle que le fournisseur livre pour un produit
  (CycloneDX en JSON ou en XML, SPDX 2.3 en JSON) puis ses documents VEX (CycloneDX VEX, OpenVEX ou
  CSAF 2.0 profil VEX). Le produit décrit par le fichier est **rapproché d'un logiciel du parc** :
  par identifiant CPE (produits et alias de la veille du parc), par purl, sinon par nom, avec un
  statut clair (**rapproché**, **ambigu**, **non trouvé**, **rapproché à la main**) ; le logiciel
  peut être choisi à la main, et la carte indique si la version est installée et combien de fois.
  Les vulnérabilités des composants (citées par le fichier ou connues de la veille du parc) sont
  montrées avec la déclaration VEX du fournisseur. Réimporter le même produit et la même version
  remplace le fichier précédent, sans doublon. L'onglet **Sécurité** du fournisseur affiche un badge
  **SBOM absent** ou le nombre de produits couverts, et la mesure A.5.21 compte les fournisseurs qui
  ont envoyé un SBOM. Lecture sûre : taille et nombre d'éléments bornés, profondeur JSON limitée,
  XML refusé s'il déclare un DOCTYPE ou des entités, aucun accès réseau.
