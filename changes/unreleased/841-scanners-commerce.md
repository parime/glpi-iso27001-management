### Added

- **Rapports des scanners du commerce : Tenable Nessus, Qualys VM et Rapid7 InsightVM** (issue #841,
  mesure A.8.8). La page **Parc > Sécurité du parc > Rapports des scanners de vulnérabilités** lit
  désormais, en plus de Greenbone / OpenVAS, les fichiers `.nessus` de Nessus, les rapports de scan
  XML de Qualys (rapport par hôte) et les exports CSV d'InsightVM, format reconnu tout seul, avec
  un fichier d'exemple fictif par outil. Même écran de rattachement des hôtes aux ordinateurs GLPI
  (nom ou adresse IP). Chaque constat indique son suivi d'un import à l'autre (apparu, présent
  depuis N jours, corrigé) et son échéance de correction d'après la politique de délais du plugin
  (Configuration, onglet Parc) ; l'historique compte les constats apparus, toujours présents et
  corrigés. Les constats dont les CVE sont déjà connues du parc pour le même ordinateur (veille des
  logiciels, EDR), ou signalées par un autre scanner, sont marqués et ne sont pas comptés deux fois
  dans la Sécurité 360° de l'ordinateur. Lecture de fichiers seulement : aucun appel aux outils.
  Formats lus d'après la documentation officielle des éditeurs, citée dans le code ; le CSV de
  Qualys n'est pas lu, ses en-têtes de colonnes n'étant pas publiés.

### Security

- **Lecture des rapports de scanners** (issue #841) : XML lu sans réseau, sans chargement de DTD
  ni entité (seule la déclaration de DTD externe des rapports Qualys est admise, sans être
  chargée), taille plafonnée, CSV lu de façon stricte (même nombre de colonnes sur chaque ligne,
  aucun octet nul), aucun chemin repris du fichier.
