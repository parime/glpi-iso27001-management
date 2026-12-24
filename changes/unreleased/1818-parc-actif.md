### Added

- **Sécurité du parc limitée au matériel actif** (issue #1818, demande d'utilisateur). Nouveau cadre
  « Matériel actif » dans l'onglet Parc de la configuration : un ou plusieurs statuts GLPI du
  matériel réellement en service. Les pages de Parc > Sécurité du parc qui comptent le parc et leurs
  indicateurs ne retiennent alors que ce matériel : vulnérabilités du parc et machines les plus
  exposées, logiciels à surveiller, fin de vie et garanties, contrôles techniques, chiffrement,
  correctifs, journalisation, supervision (Zabbix, Uptime Kuma), contrôleurs de gestion, sauvegardes,
  couverture EDR, conformité des postes, virtualisation. Un statut parent englobe ses sous-statuts
  (y compris ceux créés plus tard), comme la recherche « sous » de GLPI. Le matériel sans statut
  reste compté par défaut (case à décocher). Ces pages affichent « Parc limité aux statuts : ... »
  avec un lien vers le réglage pour qui peut le modifier ; l'onglet Sécurité 360° d'un matériel hors
  du parc actif le signale. Sans statut réglé, rien ne change.
