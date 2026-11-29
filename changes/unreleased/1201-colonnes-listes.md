### Fixed

- **Colonnes choisies conservées dans les listes du plugin** (issue #1201). Les colonnes ajoutées
  dans la fenêtre des colonnes à afficher (vue personnelle ou vue globale réglée par un
  administrateur) n'apparaissaient qu'après un tri ou un changement de page, puis disparaissaient au
  chargement suivant de la page, par exemple après une reconnexion. Le registre des risques et les
  27 autres listes qui ont des colonnes par défaut suivent désormais la vue choisie ; ces colonnes
  par défaut ne s'appliquent plus que lorsqu'aucune vue n'existe. Les vues étaient bien
  enregistrées, seulement ignorées à l'affichage : elles réapparaissent telles quelles, sans rien
  refaire, et rien n'est réécrit dans les préférences.
