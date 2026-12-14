### Security

- **Petites données d'une rubrique gardées par son droit** (issue #1559).
  - Score de maturité : chaque composante suit le droit de sa rubrique et les entités de la
    session (mesures et SoA, preuves, audits, formations ; pénalités des actions correctives en
    retard et des incidents non résolus). Une composante que la personne ne lit pas est écartée
    du calcul (« pas de donnée », son poids est réparti sur les autres) et une pénalité qu'elle ne
    lit pas compte pour zéro. Le score de la tâche planifiée et celui d'un profil qui a tous les
    droits ne changent pas, hormis le filtre d'entité désormais appliqué aux preuves et formations.
  - Notification de non-conformité : la balise de l'audit d'origine donne sa référence (« #12 »)
    et non plus son titre, les destinataires n'ayant pas forcément le droit des audits.
  - Rapport post-incident : un élément lié n'est nommé qu'avec le droit de lecture de son type.
  - Onglet « Tickets liés » d'un incident : le compteur ne compte que les tickets lisibles.
