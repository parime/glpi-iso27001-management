### Fixed

- **Incidents de sécurité : un profil coché mais refusé sait pourquoi** (issue #1625). Quand le
  groupe sécurité est réglé dans le plugin (« Groupe sécurité (facultatif) »), un utilisateur hors de
  ce groupe ne voit pas le module, quels que soient les droits de son profil. La liste s'ouvrait vide
  et le menu disparaissait sans explication, ce qui faisait chercher une case manquante dans le
  profil : la liste et la fiche d'un incident le refusent désormais avec un message qui nomme le
  groupe (et, pour qui peut modifier la configuration du plugin, un lien vers le réglage). L'onglet
  GRC Manager des profils signale ce groupe et explique la ligne « Incidents de sécurité » : « Voir
  (auteur) » ouvre les incidents dont la personne est demandeur, observateur, assignée ou membre de
  l'équipe d'intervention, « Voir tout » tous ceux de ses entités ; comme pour les changements de
  GLPI, cette ligne n'a pas de case « Lire ». Aucun droit n'est modifié.
