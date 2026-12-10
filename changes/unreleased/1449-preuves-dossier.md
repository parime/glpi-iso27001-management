### Added

- **Preuves tirées d'un dossier surveillé ou d'une bibliothèque SharePoint** (issue #1449, suite de
  #145, #886 et #933). Dans l'onglet **Validités des preuves** d'une mesure, d'un risque fournisseur,
  d'un audit ou d'une politique, chaque preuve datée peut suivre une source :
  - un sous-dossier du **dossier des preuves**, lui-même sous le dossier des fichiers de GLPI ;
  - un dossier d'une **bibliothèque SharePoint** autorisée par l'administrateur, lue par la connexion
    Microsoft Entra ID existante (Microsoft Graph, permissions d'application Sites.Read.All et
    Files.Read.All), seulement en lecture (GET).
  - Quand un fichier plus récent y apparaît, GRC **propose** une nouvelle date de validité (date du
    fichier + durée de validité de la source, 365 jours par défaut) ; une validité déjà plus longue
    n'est jamais raccourcie. La preuve ne change que sur clic (« Renouveler la validité » ou
    « Ignorer ce fichier ») ; la décision est inscrite au journal d'audit (maîtrise des informations
    documentées, clause 7.5.3). Une preuve à rythme récurrent (#886) prend la date du fichier comme
    dernière collecte.
  - Vérification sur clic (« Vérifier maintenant ») ou par l'action automatique quotidienne
    `evidencesourcewatch`, **désactivée par défaut**.
  - Réglages dans **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
    **Preuves : sources surveillées** : dossier des preuves, bibliothèques SharePoint autorisées (une
    par ligne, « adresse du site | bibliothèque »), taille maximale d'un fichier, interrupteur de la
    vérification automatique. Aucune nouvelle entrée de menu.

### Security

- Sources des preuves (issue #1449) : chemins normalisés, sans « .. » ni chemin absolu, et vérifiés
  sur le chemin réel (un lien symbolique qui sortirait du dossier des preuves est refusé) ; seuls les
  fichiers ordinaires du dossier aux extensions de documents, tableaux, images et exports texte, sous
  la taille maximale, sont retenus (ni scripts, ni programmes, ni archives, ni pages web, ni fichiers
  cachés). Aucun fichier n'est ouvert, déplacé ni écrit ; rien n'est écrit dans SharePoint. Seules
  les bibliothèques listées par un administrateur (droit de modifier la configuration de GLPI)
  peuvent être choisies, et une adresse hors de `*.sharepoint.com` est refusée.
