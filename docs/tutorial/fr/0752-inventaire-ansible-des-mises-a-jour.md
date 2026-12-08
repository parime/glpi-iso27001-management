### Inventaire Ansible des postes à mettre à jour (mesure A.8.8)

Pour enchaîner sur le correctif, la page des vulnérabilités du parc fournit la liste des
ordinateurs à mettre à jour sous la forme d'un inventaire Ansible. Il faut le droit de lecture des
ordinateurs.

1. Ouvrez Parc > Sécurité du parc > **Vulnérabilités du parc**, cadre **Statut des versions
   installées**. Le bouton **Inventaire Ansible** apparaît quand au moins une version est « à mettre
   à jour » ou en « action requise ».
2. Le fichier téléchargé suit le format INI de la documentation d'Ansible : une section par
   logiciel, par exemple `[grc_update_google_chrome_12]`, avec un ordinateur par ligne, puis le
   groupe parent `[grc_updates:children]`.
3. Seul le nom GLPI de l'ordinateur est écrit, sans adresse ni variable. Un ordinateur dont le nom
   n'est pas un nom d'hôte valide (espace, accent, souligné) est laissé de côté : corrigez son nom
   dans GLPI pour qu'il apparaisse.
4. L'export tient compte de vos entités et il est inscrit au journal d'audit du plugin.
5. Exemple : `ansible-playbook -i inventaire-ansible-mises-a-jour.ini -l grc_update_google_chrome_12
   mise-a-jour.yml`.
