### Added

- **Dangers et risques professionnels** (issue #1508, lot 1, ISO 45001 exigence 6.1.2). Nouvelle
  rubrique **Santé et sécurité au travail (ISO 45001)**, sous son propre droit (donné au seul
  Super-Admin à l'installation), affichée seulement quand ISO 45001 est active et que le profil a
  l'accès à la norme. Sa page **Dangers et risques professionnels** est le registre des risques par
  unité de travail (lieu de GLPI au besoin) : type de danger, situation d'exposition, personnes
  exposées, cotation initiale gravité x probabilité de 1 à 4 (niveau élevé dès 9, moyen dès 4, grille
  par défaut), mesures en place et cotation résiduelle (jamais au-dessus de l'initiale), actions de
  prévention avec leur type dans l'ordre des principes généraux de prévention, échéance et
  responsable, date de la dernière mise à jour (au moins annuelle). Le statut (identifié, actions en
  cours, maîtrisé) est choisi par l'utilisateur ; un risque élevé traité seulement par la protection
  individuelle est signalé. **Créer la non-conformité** la rattache à ISO 45001 (exigence 6.1.2).
  Indicateurs au-dessus de la liste (niveau actuel, actions en retard, mises à jour attendues), carte
  **Risques professionnels élevés** pour le tableau de bord ; l'export CSV ou PDF de la liste donne
  l'inventaire d'un document unique d'évaluation des risques. Sources publiques citées (INRS) ; aucun
  texte de norme repris.
