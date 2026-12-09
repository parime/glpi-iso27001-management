### Added

- **OSCAL : catalogues et profils en XML et YAML, profils imbriqués** (issue #1432, suite de #1369
  et #1382).
  - L'import d'un catalogue et l'application d'un profil lisent les trois formats officiels d'OSCAL
    1.2.3 (JSON, XML, YAML), reconnus d'après le contenu du fichier, avec la même validation et les
    mêmes messages : schéma XSD officiel du NIST pour le XML (copié dans `resources/oscal/v1.2.3`),
    schéma JSON pour le JSON et le YAML. Un même catalogue donne les mêmes exigences dans les trois
    formats.
  - XML lu sans DOCTYPE ni entités (protection contre les entités externes, XXE) et sans accès
    réseau.
  - Profil qui importe d'autres profils : ils s'envoient ensemble dans le même champ (10 fichiers au
    plus), reconnus par leur nom de fichier ou par une ressource de l'annexe (`#uuid`), même publiés
    dans un autre format. Le profil importé est résolu d'abord ; le profil qui l'importe ne retient
    que parmi ses mesures, et ses réglages de paramètres remplacent ceux du profil importé. Boucles
    refusées, 8 niveaux au plus. Aucune adresse citée n'est ouverte : le catalogue est le référentiel
    choisi. L'aperçu montre ce que désigne chaque import.
  - Nouvelle dépendance `symfony/yaml` (lecture du YAML), absente de GLPI 11 et de GLPI 12.
