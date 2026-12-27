### Added

- **Norme ISO 50001 : management de l'énergie** (issue #1812). Nouvelle norme « ISO 50001 : énergie »
  dans l'encadré « Normes actives » (configuration du plugin, onglet Général), désactivée par défaut,
  avec son accès dans l'onglet GRC Manager des profils. Elle rejoint les normes certifiables
  (préparation à la certification, cartes par norme du tableau de bord, responsable du système de
  management, rattachement des objectifs, audits, non-conformités et revues de direction).
- **Rubrique « Énergie (ISO 50001) »** du menu GRC, sous son propre droit (seul le Super-Admin le
  reçoit à la mise à jour), visible quand la norme est active :
  - **Usages énergétiques significatifs** (revue énergétique, exigence 6.3) : énergie, famille
    d'usage (informatique et salles serveurs, chauffage et climatisation, éclairage, procédés...),
    consommation annuelle estimée en kWh (et son équivalent en TJ), significatif ou non et pourquoi,
    variables pertinentes, personnes dont le travail influe sur l'usage, pistes d'amélioration, lieu
    de GLPI, revue périodique (12 mois par défaut) ;
  - **Indicateurs de performance énergétique** (exigences 6.4, 6.5, 6.6 et 9.1.1) : usage suivi,
    situation énergétique de référence (valeur et période), normalisation, cible et échéance,
    mesures avec évolution et écart à la référence en pourcentage ; chaque nouvelle valeur s'ajoute
    aux mesures de l'objectif lié, comme pour les indicateurs environnementaux d'ISO 14001 ;
  - **Plans d'action énergie** (exigences 6.2 et 10.2) : usage et indicateur visés, objectif,
    responsable, échéance, mêmes statuts que les autres plans d'action du plugin, gains attendus et
    constatés en kWh par an, méthode de vérification ;
  - **Exigences d'ISO 50001** : articles 4 à 10 résumés avec nos mots (aucun texte de la norme), l'écran
    qui aide à répondre à chacune, et le rappel de la directive (UE) 2023/1791, article 11 (système de
    management de l'énergie au-delà de 85 TJ par an au plus tard le 11 octobre 2027, audit
    énergétique au-delà de 10 TJ), avec la consommation estimée des usages enregistrés en TJ.
  Chaque fiche peut créer sa non-conformité rattachée à ISO 50001. Trois cartes du tableau de bord :
  usages énergétiques significatifs, indicateurs énergétiques à mesurer, actions énergie en retard.
