### Added

- **Licences des images et alertes d'exécution de l'inventaire Docker** (issue #2000, mesures A.5.32 et
  A.8.16). Avec le plugin Inventaire Docker 0.34.0 ou plus récent, le champ « Preuves de l'inventaire
  Docker » montre sur A.5.32 les services dont le SBOM est connu et ceux qui ont une licence surveillée
  ou inconnue, et sur A.8.16 les alertes de Falco des derniers jours, par priorité, avec la dernière
  lecture de chaque connexion. Un service sans SBOM, une liste de licences vide ou une lecture ancienne
  sont signalés. Lecture seule ; rien ne change sans le plugin ou avec une version plus ancienne.
