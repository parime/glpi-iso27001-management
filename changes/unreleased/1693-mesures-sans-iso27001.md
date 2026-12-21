### Changed

- **Mesures de sécurité sans ISO 27001 : plus de SoA ni d'approbation** (issue #1693). Quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple), la rubrique s'appelle
  **Mesures de sécurité** dans le menu GRC et dans la liste de démarrage, sa description et l'en-tête
  de la liste des mesures ne citent plus la Déclaration d'applicabilité ni la clause 6.1.3, et l'aide
  de la page ne demande plus de faire approuver la SoA. Avec plusieurs entités, le bandeau du
  périmètre parle des **mesures propres** ou **héritées** de l'entité au lieu de sa SoA. Le bouton **Approbation par la direction** et
  les rappels d'approbation de la SoA sont masqués, au lieu de mener à une page refusée. Avec
  ISO/IEC 27001 active, rien ne change. Règle commune : `IsmsWording`.
