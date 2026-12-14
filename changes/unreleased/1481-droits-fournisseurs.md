### Added

- **Droits par rubrique : rubrique « Sécurité des fournisseurs »** (issue #1481, suite de #1478).
  Un nouveau droit « Sécurité des fournisseurs » ouvre les risques fournisseurs, les évaluations,
  les questionnaires et leurs modèles, la posture et les signalements des fournisseurs, avec
  l'onglet sécurité de la fiche fournisseur, les cartes des fournisseurs du tableau de bord et les
  outils fournisseurs du serveur MCP. Un profil qui n'a que ce droit (avec la lecture des
  fournisseurs de GLPI) ne voit que cette rubrique du plugin. À la mise à jour, chaque profil reçoit
  pour ce droit la valeur qu'il avait pour les registres sensibles, que ces écrans exigeaient :
  personne ne gagne ni ne perd un accès. Le droit « Registres sensibles » garde les vulnérabilités
  du parc, les flux réseau et l'audit de l'Active Directory. Changer la taille de la matrice des
  risques demande les droits des risques et des fournisseurs. Les personnes déjà connectées doivent
  se reconnecter.
