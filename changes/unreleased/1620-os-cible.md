### Fixed

- **Vulnérabilités du parc : le système d'exploitation visé par une CVE est pris en compte**
  (issue #1620). NVD décrit parfois un même logiciel avec des plages de versions différentes selon
  le système (champ `target_sw` des critères CPE) : par exemple une CVE de FortiClient qui touche la
  version installée sous Linux seulement. Un poste Windows recevait aussi ces CVE. Le système de
  chaque machine, lu dans l'inventaire GLPI, est désormais comparé aux systèmes visés par les
  critères qui couvrent la version installée : la CVE n'est plus rattachée à un poste dont le
  système n'est pas visé (onglet « Vulnérabilités » de l'actif, nombre de machines, classement des
  machines, machines liées aux tickets automatiques). Si aucune machine de la version n'est sur un
  système visé, la CVE passe dans le bloc des vulnérabilités écartées, avec la raison (« Ne
  concerne que Linux, pas le système de ces machines »). Par prudence, une machine dont le système
  est inconnu ou non classable garde la CVE, comme une CVE dont les critères ne précisent pas de
  système. Les données existantes restent valables et sont recalculées au passage suivant de la
  tâche planifiée.
