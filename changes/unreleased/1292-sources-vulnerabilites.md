### Added

- **Vulnérabilités du parc : correctifs Debian et Ubuntu** (issue #1338, partie de #1292, mesure
  A.8.8). Un paquet Debian ou Ubuntu dont la version de distribution est corrigée (par exemple
  `openssl 3.0.15-1~deb12u1` sur Debian 12) n'est plus signalé, même si NVD juge vulnérable son
  numéro amont. Les versions corrigées viennent du suivi de sécurité de Debian et du suivi des CVE
  d'Ubuntu, au format OSV (OSV.dev) ; les versions sont comparées comme dpkg (époque, `~`,
  révision). Une CVE n'est écartée que si toutes les machines qui portent la version ont une
  distribution qui la corrige. La page des vulnérabilités du parc liste à part les CVE écartées,
  avec la raison (« Corrigée par Debian 12 dans 3.0.15-1~deb12u1 »). Les versions de paquets avec
  une époque ou un `~`, jusqu'ici « à vérifier à la main », sont interrogées par leur version amont.
- **Vulnérabilités du parc : enregistrements CVE du CNA** (issue #1339, partie de #1292). Pour
  7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk et curl,
  les CVE que NVD n'a pas encore décrites par des plages de versions sont lues dans le dépôt public
  cvelistV5 (versions touchées du CNA, puis de CISA ADP, schéma CVE JSON 5) et comparées aux
  versions installées. Elles portent le badge « Enregistrement CVE ». Une version en texte libre
  n'est jamais interprétée.
- Réglages dans Configuration > Plugins > GRC Manager, onglet Parc, bloc « Sources qui affinent
  les vulnérabilités du parc » (activés par défaut, lus seulement si l'enrichissement NVD l'est).
  Rien de l'inventaire n'est envoyé : seuls l'identifiant public d'une CVE ou le nom d'un logiciel
  de la liste fixe figurent dans les requêtes.
