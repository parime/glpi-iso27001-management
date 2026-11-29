### Fixed

- **Bouton « Épingler ce panneau » des recherches enregistrées** (issue #1201, second point). Dans le
  registre des risques et les autres listes du plugin, épingler le panneau des recherches
  enregistrées (icône étoile) ne faisait rien : le script du cœur envoyait le type d'objet sans ses
  barres obliques inverses (« GlpiPluginGrcmanagerRisk »), que GLPI refusait. Le bouton envoie
  désormais le type complet ; le panneau reste ouvert au prochain affichage et se détache d'un
  nouveau clic, comme pour les listes du cœur.
