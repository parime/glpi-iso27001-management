### Added

- **Droits par rubrique : rubrique « Risques »** (issue #1481, suite de #1478). Un nouveau droit
  « Risques » ouvre les rubriques « Risques » et « Analyses de risques » : registre des risques,
  risques signalés, appétence, indicateurs de risque, liens de cause à effet, études EBIOS RM,
  analyses d'impact et événements de perte, avec lecture, création, modification, corbeille et
  suppression. Il se règle dans Administration > Profils > (profil) > onglet **GRC Manager**. Un
  profil qui n'a que ce droit ne voit que ces rubriques ; le droit « Registres sensibles » garde les
  risques fournisseurs, les vulnérabilités du parc, les flux réseau et l'audit de l'Active Directory.
  À la mise à jour, chaque profil reçoit pour ce droit la valeur qu'il avait pour les registres
  sensibles, que le registre des risques exigeait : personne ne gagne ni ne perd un accès. Les
  profils prêts à l'emploi de la gestion des risques reçoivent ce droit à la place des registres
  sensibles. Les personnes déjà connectées doivent se reconnecter.

### Security

- **Cartes des risques gardées par le droit des risques** (issue #1481). Les cartes du tableau de
  bord tirées des risques (dont « Actions de traitement en retard », qui suivait le seul droit
  commun du SMSI) et la tendance mensuelle des risques demandent le droit « Risques ». Changer la
  taille de la matrice des risques demande aussi ce droit.
