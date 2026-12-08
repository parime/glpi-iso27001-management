### Moins de faux positifs : correctifs Debian et Ubuntu, enregistrements CVE (mesure A.8.8)

NVD décrit les vulnérabilités par le numéro de version d'origine des logiciels. Deux sources
publiques corrigent ses résultats : les correctifs des distributions Debian et Ubuntu, et les
enregistrements CVE publiés par l'organisme qui a attribué la CVE (CNA). Il faut l'enrichissement
NVD activé et le droit « Registres sensibles » du plugin.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, bloc **Sources qui affinent les
   vulnérabilités du parc**. Les deux interrupteurs sont activés par défaut. Rien de l'inventaire
   n'est envoyé : les enregistrements sont téléchargés puis comparés sur le serveur GLPI.
2. La tâche automatique « parkvulnerabilitysync » lit, pour chaque CVE déjà trouvée dans le parc,
   la version corrigée par Debian (Debian 12, 13...) et par Ubuntu (22.04, 24.04...). Les versions
   sont comparées comme dpkg : `3.0.15-1~deb12u1` est plus récente que `3.0.14-1~deb12u2`.
3. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**. Une CVE corrigée par le paquet
   installé sur toutes les machines concernées n'est plus comptée : elle apparaît dans le cadre
   **Écartées : corrigées par la distribution Linux**, avec la raison, par exemple « Corrigée par
   Debian 12 dans 3.0.15-1~deb12u1 ». Si une seule machine tourne sous un autre système, ou si la
   distribution n'a pas encore publié de correctif, la CVE reste signalée.
4. Pour 7-Zip, Notepad++, VLC, PuTTY, WinSCP, FileZilla, Wireshark, OpenVPN, TeamViewer, AnyDesk et
   curl, une CVE que NVD n'a pas encore analysée est lue dans l'enregistrement CVE (versions
   touchées du CNA, ou de la CISA). Elle porte le badge **Enregistrement CVE** ; le badge ouvre
   l'enregistrement sur cve.org. Une version écrite en texte libre (« 2.6.9 and earlier ») n'est
   jamais interprétée : la CVE n'est alors pas signalée sur cette base.
