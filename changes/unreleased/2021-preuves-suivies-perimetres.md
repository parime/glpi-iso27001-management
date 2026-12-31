### Added

- **Import du nouveau fichier d'une preuve suivie** (issue #2021, article 7.5). Quand une source surveillée
  propose un renouvellement, **Importer le fichier et renouveler** copie le fichier dans les documents de
  GLPI, le rattache à l'élément et renouvelle la validité. Seulement sur clic : la vérification ne lit que
  les noms, les tailles et les dates.
- **Plusieurs périmètres pour le dossier de preuves planifié** (issue #2021) : chacun a sa fréquence, sa
  personne responsable et son nombre de dossiers conservés. Le réglage existant est gardé. L'échec d'un
  périmètre n'empêche pas les autres.
- **Deux notifications, livrées désactivées** (issue #2021) : « Renouvellement de preuve proposé », à la
  personne responsable du renouvellement, et « Dossier de preuves planifié prêt », à qui peut lire le dossier.

### Fixed

- **Preuves suivies dans un très grand dossier** (issue #2021) : au-delà de 1 000 fichiers, sur le serveur ou
  dans SharePoint, le plus récent pouvait être manqué. Le dossier est lu jusqu'au bout ; s'il est trop
  grand, la page le dit et aucun renouvellement n'est proposé.
