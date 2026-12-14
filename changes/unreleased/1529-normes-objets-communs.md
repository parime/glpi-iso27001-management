### Added

- **Objets communs filtrés par norme** (issue #1529, deuxième partie). Les audits,
  non-conformités, objectifs, revues de direction et politiques peuvent être rattachés à une ou
  plusieurs normes. Un objet rattaché n'est lu, modifié ou supprimé que par un profil qui a accès à
  une de ses normes, en plus du droit de sa rubrique ; un objet sans rattachement reste visible de
  tout profil qui a accès à au moins une norme (une installation ISO 9001 seule voit ainsi tous ses
  objets). Le filtre s'applique aux fiches, aux listes et recherches, et aux cartes du tableau de
  bord (audits par statut, non-conformités ouvertes, actions en retard). Un profil sans accès à
  aucune norme ne voit plus ces écrans. Aucun objet existant n'est rattaché : rien ne change à la
  mise à jour.
