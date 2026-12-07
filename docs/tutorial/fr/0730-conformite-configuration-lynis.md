### Importer les résultats de Lynis et les déposer dans un dossier surveillé (mesure A.8.9)

Lynis (CISOfy, logiciel libre) audite la configuration d'une machine Linux ou Unix. La page de la
conformité de configuration lit ses résultats comme ceux d'OpenSCAP ({{step:0420-measure-configuration-compliance-with-openscap}}) :
elle ne lance aucune analyse et ne modifie rien sur les machines.

1. Sur la machine, lancez `lynis audit system --quiet`. Lynis écrit le rapport
   `/var/log/lynis-report.dat` et le journal `/var/log/lynis.log` ; l'un ou l'autre s'importe.
2. Ouvrez Sécurité technique > **Conformité de configuration**. Dans **Importer des résultats
   d'analyse (OpenSCAP, Lynis)**, choisissez le fichier et cliquez sur **Importer**. Un fichier
   d'exemple Lynis fictif est téléchargeable. Le format est reconnu d'après le contenu du fichier.
3. Chaque avertissement de Lynis devient une règle de gravité haute, chaque suggestion une règle de
   gravité basse. Le taux est la part des tests exécutés sans constat ; l'indice de durcissement de
   Lynis s'affiche comme score de l'outil dans le détail de l'analyse.
4. Pour importer sans passer par le navigateur, ouvrez Configuration > Plugins > GRC Manager, onglet
   **Connecteurs**, bloc **Conformité de configuration : dossier surveillé**. Indiquez un dossier
   relatif au dossier des fichiers de GLPI (par exemple `_plugins/grcmanager/configscan`), cochez
   **Importer automatiquement toutes les heures** et enregistrez : l'action automatique
   `configscanimport`, désactivée par défaut, est alors activée. Il faut le droit de modifier le
   plugin et la configuration de GLPI.
5. Déposez les fichiers dans ce dossier (copie planifiée depuis les machines, partage...). Chaque
   fichier lu est rangé dans `imported` ou `rejected`. Le bouton **Importer le dossier maintenant**
   fait un passage tout de suite. Les résultats sans ordinateur du même nom vont dans l'entité racine,
   à rattacher sur la page.
6. Au tableau de bord, ajoutez la carte **Ordinateurs avec une règle de configuration de gravité
   haute en échec** : un clic ouvre la liste réduite à ces ordinateurs.

CIS-CAT : les rapports ARF de CIS-CAT Pro suivent le format SCAP standard lu par la page, mais aucun
fichier CIS-CAT réel n'a été vérifié ; les exports CSV et JSON de CIS-CAT ne sont pas lus.
