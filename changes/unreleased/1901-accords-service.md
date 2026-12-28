### Added

- **Accords, rapports et revues de service par client** (issue #1901, ISO/IEC 20000-1). Une nouvelle
  entrée **Assistance > Accords de service**, visible quand le référentiel ISO/IEC 20000-1 est activé,
  décrit ce qui est convenu avec chaque client : services couverts (applications de GLPI), SLA promis et
  part de tickets à traiter dans les délais, interlocuteurs, contrat, fréquence des rapports et des revues.
- Le **rapport de service** d'une période reprend les tickets, le respect des SLA, les incidents majeurs,
  les changements, la satisfaction et les réclamations du client. Une fois émis, il ne change plus et se
  télécharge en PDF. Un chiffre qui ne peut pas être mesuré s'affiche « inconnu » avec sa raison, jamais
  « respecté ». Rien n'est envoyé au client.
- La **revue de service** garde les participants, les constats et les décisions ; chaque action devient une
  non-conformité suivie. Close, elle ne change plus.
- Les rapports à produire et les revues à tenir apparaissent dans **Mon espace GRC** du responsable, et
  les accords, revues et rapports comptent dans les preuves ISO/IEC 20000-1. Les fréquences et l'objectif
  proposés se règlent dans la configuration du plugin, onglet **Référentiels**.
