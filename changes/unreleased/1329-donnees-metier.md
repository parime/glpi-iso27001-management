### Added

- **Données métier, distinctes des actifs informatiques** (issue #1329, mesures A.5.9, A.5.12 et
  A.5.30). Nouvelle page **Assistance > Crise et continuité > Données métier** : chaque donnée
  (fichier clients, paie, plans de fabrication...) a un responsable, une classification C/I/D, un
  RPO (perte de données maximale admissible) et l'indication des données personnelles. L'onglet
  **Processus métier** de la donnée et le nouvel onglet **Données métier** du processus lient les
  deux, avec l'usage (crée, modifie, lit) : on part du processus comme de la donnée. Un processus
  qui crée ou modifie la donnée lui impose son RPO, et un écart est signalé. L'onglet **Stockage et
  traitement** liste les applications, bases, serveurs ou fournisseurs qui la stockent ou la
  traitent, et signale ceux qui ne tiennent pas son RPO ; l'élément montre à son tour un onglet
  **Données métier**. La **cartographie du SI** a une couche **Données métier** entre les
  applications et les processus (une donnée n'apparaît plus parmi les serveurs) et propose de
  partir d'une donnée. Dans le **registre des risques**, une donnée métier se lie comme actif
  support (champ **Données métier liées**, onglet **Risques** de la donnée), avec sa propre
  classification C/I/D.
