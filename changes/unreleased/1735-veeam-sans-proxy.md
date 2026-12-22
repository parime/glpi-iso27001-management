### Fixed

- **Connecteur Veeam derrière le proxy de GLPI** (issue #1735). Quand un proxy est réglé dans GLPI
  et que le serveur Veeam a une adresse interne, le proxy ne pouvait pas le joindre et répondait
  par sa propre page d'erreur (HTTP 502 de Squid) ; le connecteur affichait alors « vérifiez la
  révision de l'API REST », ce qui orientait vers une fausse piste. Nouveau réglage **Ne pas passer
  par le proxy de GLPI** dans les réglages du connecteur Veeam : GLPI appelle alors le serveur
  directement (les autres contrôles des connexions sortantes restent appliqués, et les adresses
  internes doivent toujours être autorisées). Une réponse qui vient visiblement du proxy (en-tête
  `X-Squid-Error`, ou code 502, 503 ou 504 avec un en-tête `Via` ou une page HTML) donne un message
  dédié qui propose ce réglage ou de vérifier le proxy, sans plus évoquer la révision de l'API ; le
  diagnostic (code HTTP, extrait de la réponse) reste affiché.
