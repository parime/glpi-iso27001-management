### Fixed

- **Document sans fichier** (issue #2056). Un clic sur un document d'une politique à lire menait à une page d'erreur
  technique quand le document était un lien web ou quand son fichier n'était plus sur le serveur. Un lien web s'ouvre
  maintenant à son adresse, dans un nouvel onglet, avec le nom du site affiché, et sa consultation est enregistrée comme
  celle d'un fichier. Un fichier absent est signalé avant le clic, avec la marche à suivre ; le gestionnaire de la
  politique le voit sur la fiche. Même comportement pour les demandes de preuves, les copies de quiz, les versions
  approuvées, les dossiers et rapports archivés, les preuves de tests de reprise et de communication.
