### Fixed

- Indicateurs de risque (KRI) : la liste s'ouvre de nouveau rapidement. Le filtre des indicateurs visibles, appliqué à chaque requête de la liste, vérifiait chaque source automatique pour chaque entité active et reconstruisait à chaque fois la liste des sources ; il vérifie maintenant les droits une fois par source et le périmètre une fois par entité, et les indicateurs alimentés par une recherche enregistrée sont jugés sans relire leur recherche un par un. Mêmes colonnes, mêmes indicateurs visibles (#1263).
