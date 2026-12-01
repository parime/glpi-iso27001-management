### Added

- **Taxonomie hiérarchique des risques et appétence par catégorie** (issue #1181, ISO/IEC 27001
  clause 6.1.2, ISO/IEC 27005 et ISO 31000 : critères de risque déclinés par catégorie).
  - Configuration, onglet **Risques**, bloc **Taxonomie des risques** : ajout de familles aux cinq
    familles d'origine (stratégique, financier, conformité, fraude, réputation...) et de
    sous-catégories sur cinq niveaux au plus, avec un code court ; renommage ; suppression refusée
    tant qu'une catégorie porte des risques, des indicateurs ou des sous-catégories.
  - Page **Appétence et tolérance au risque** présentée en arbre : appétence, tolérance et
    déclaration d'appétence à chaque niveau, avec l'approbateur et la date ; une sous-catégorie sans
    réglage propre hérite de son parent le plus proche, puis de la famille (« Héritée de... »), et
    chaque ligne compte les risques ouverts dans, au-dessus de l'appétence et au-delà de la tolérance.
  - Fiche du risque : **sous-catégorie** (la famille la suit), **vélocité** (délai avant les effets)
    et **tendance** (en hausse, stable, en baisse), catégorie dont vient l'appétence appliquée.
  - Registre : colonnes et filtres **Sous-catégorie**, **Position par rapport à l'appétence**
    (enregistrée et recalculée à chaque changement d'appétence), **Vélocité** et **Tendance** ; les
    cartes du tableau de bord, les indicateurs et l'acceptation formelle tiennent compte de
    l'appétence héritée.
  - Mise à jour sans déplacement de données : les risques existants gardent leur famille, sans
    sous-catégorie, et leur position est calculée une fois.
