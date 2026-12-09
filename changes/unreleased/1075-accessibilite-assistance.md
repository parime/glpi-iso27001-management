### Fixed

- **Accessibilité de la rubrique « Assistance : incidents de sécurité et crise »** (issue #1075, suite
  de #663, niveau AA du RGAA 4.1 et des WCAG 2.2) : accueil « Crise et continuité », scénarios et
  exercices de crise, salle de crise et bilan d'exercice, programme des tests de reprise, état des
  services, modèles de messages de crise, procédures de remédiation et onglets de la fiche d'un
  incident de sécurité (classification, remédiation, communication de crise, cellule de crise,
  rapport post-incident, MITRE ATT&CK, journal des actions, contacts officiels, effet domino).
  - Ordre des titres : cartes et sections de `h3` ou `h4` à `h2` sous le titre de la page, sous-titres
    en `h3` (apparence inchangée) ; sections de la fiche d'un scénario de crise au niveau 2 ;
    colonnes d'actions de la salle de crise et du bilan nommées pour les lecteurs d'écran.
  - Thème clair : boutons « contour » (Rapport PDF, Ajouter les scénarios types, Changer l'état,
    Marquer la liste comme revue, Ajouter) assombris dans leur teinte ; boutons « Valider le
    bilan », « Lancer l'exercice » et « Activer la cellule de crise » sur un vert ou un rouge plus
    foncé ; textes verts, rouges et orange plus contrastés ; pastilles de la phase en cours et des
    tactiques MITRE ATT&CK observées plus foncées.
  - Thème sombre : textes de couleur, libellés des champs de la fiche d'un incident, aides des
    formulaires et boutons pleins éclaircis ou contrastés.
  - Focus clavier net sur les boutons, liens et champs ; liens des aides soulignés ; lien PDF du
    journal des actions annoncé comme indisponible quand le journal est vide ; chaîne d'attaque MITRE
    ATT&CK conforme à ARIA (éléments de liste).
