### Added

- **Vulnérabilités du parc : postes d'un logiciel, avec architecture et adresse IP** (issue #1493,
  suite de #1492). Le nombre de postes d'une vulnérabilité ou d'une version installée ouvre la
  liste des postes qui ont le logiciel : version, architecture (`glpi_softwareversions.arch`, lue à
  part), adresse IP de contact de l'agent d'inventaire (`glpi_agents.remote_addr`, seulement avec
  le droit de lecture des ordinateurs) et date du dernier inventaire avec l'heure. Exports CSV et
  PDF avec les mêmes colonnes et les mêmes droits ; seuls les postes des entités actives
  apparaissent, et les exports sont journalisés.
