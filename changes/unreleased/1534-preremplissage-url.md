### Security

- **Formulaires préremplis depuis l'URL : seulement les objets lisibles** (issue #1534). À la
  création d'un questionnaire client, d'une évaluation fournisseur, d'une évaluation de sécurité
  physique, d'un sous-traitant, d'une analyse de transfert, d'un système d'IA, d'un dossier
  d'homologation ou d'un événement de perte, le fournisseur, l'entité cliente, le lieu, le risque,
  le traitement ou l'application reçus dans l'adresse ne sont repris que s'ils existent, que
  l'utilisateur a le droit de les lire et qu'ils sont visibles depuis les entités de la session.
  Sinon ils sont ignorés : le formulaire n'affiche plus le nom d'un objet d'une autre entité.
