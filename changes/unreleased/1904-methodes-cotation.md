### Added

- **Méthodes de cotation CVSS, OWASP et DREAD, projetées sur la matrice de l'organisation** (issue
  #1904). Trois méthodes facultatives, à activer dans la configuration du plugin (onglet Risques,
  cadre « Méthodes de cotation ») : CVSS 3.1 et 4.0 (vecteur collé, ou repris d'une CVE déjà connue
  de la veille), OWASP Risk Rating et DREAD (grille de réponses, menaces STRIDE liées au risque
  affichées). Depuis la fiche du risque, une page calcule le résultat, explique le calcul et propose
  une probabilité et un impact pour toutes les tailles de matrice permises. La personne applique la
  proposition, ou la modifie avec un motif ; la validation des modifications de cotation, l'appétence
  et l'historique s'appliquent comme pour toute autre modification. Un score CVSS mesure une gravité,
  pas un risque : il ne sert qu'à l'impact, et la vraisemblance n'est proposée que si le vecteur
  donne la maturité de l'exploitation. Correspondance avec les niveaux réglable. Rien ne change pour
  les risques déjà cotés, et aucune méthode n'est active par défaut.
