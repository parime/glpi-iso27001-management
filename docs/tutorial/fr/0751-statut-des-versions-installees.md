### Statut des versions installées : à jour, à mettre à jour, action requise (mesure A.8.8)

Chaque version installée d'un logiciel surveillé est comparée à une version de référence, avec la
raison du statut sur chaque ligne. Il faut le droit « Registres sensibles » du plugin.

1. Ouvrez Configuration > Plugins > GRC Manager, onglet **Parc**, bloc **Statut des versions
   installées**. L'interrupteur des versions des éditeurs est activé par défaut ; il sert si
   l'enrichissement NVD est activé. Le **délai de déploiement** vaut 7 jours (de 0 à 90).
2. Une fois par jour, la tâche automatique « parkvulnerabilitysync » lit la version stable de Chrome
   déployée pour tous les utilisateurs (API VersionHistory de Google) et la version stable d'Edge
   (liste de mises à jour de Microsoft), pour Windows, macOS et Linux. Une réponse inattendue, ou
   une liste dont la dernière publication date de plus de 45 jours, est ignorée : le bloc l'indique
   à côté de la date de la dernière lecture. Rien de l'inventaire n'est envoyé.
3. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**, cadre **Statut des versions
   installées**. La colonne **Pourquoi** explique chaque statut :
   - Chrome ou Edge plus ancien que la version publiée pour la plateforme des machines : « à mettre
     à jour » jusqu'à la fin du délai, puis « action requise » ;
   - pas de délai si une CVE exploitée (CISA KEV) ou une CVE de score CVSS 7 ou plus touche cette
     version exacte : « action requise » tout de suite ;
   - autres logiciels : comparés à la version la plus récente trouvée dans GLPI. Une version plus
     ancienne est « à mettre à jour », jamais « action requise », car cette référence ne dit pas si
     l'éditeur a publié un correctif ;
   - « inconnu » quand il n'y a pas de référence, ou quand le numéro de version ne se compare pas
     (par exemple un paquet Debian `1:2.3-1~deb12u1`).
