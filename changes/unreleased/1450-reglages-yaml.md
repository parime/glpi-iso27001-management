### Added

- **Réglages en fichier (YAML)** (issue #1450, clause 7.5.3) : nouveau cadre « Réglages en fichier
  (YAML) » dans l'onglet **Général** de la configuration du plugin, pour versionner les réglages,
  les faire relire ou les recopier d'une instance de test vers la production.
  - **Export** : un fichier YAML lisible et trié (matrice des risques avec ses libellés, délais et
    seuils, modules et référentiels activés, réglages des connecteurs). Aucun secret : mots de
    passe, jetons et clés (configurations chiffrées par GLPI, ou dont le nom désigne un secret)
    sont remplacés par le repère `<secret not exported>`. L'état technique tenu par le plugin
    (dates de dernière lecture, curseurs, marqueurs de migration) n'est pas exporté.
  - **Import** : le fichier envoyé n'est appliqué qu'après un aperçu des différences, ligne par
    ligne (valeur actuelle, valeur du fichier) ; seules les lignes cochées sont appliquées, et
    chaque changement est inscrit au journal d'audit (avant, après). Le repère d'un secret garde la
    valeur en place ; un secret ne se saisit jamais depuis un fichier.
  - Refusés et listés avec leur raison : clé inconnue de l'instance (l'import n'écrit que des
    réglages déjà présents du plugin, jamais la configuration de GLPI), état technique, valeur
    d'une autre nature que celle en place, groupe ou entité absent, autre taille de matrice (elle
    change par son écran dédié).
  - Fichier de 256 Ko au plus, lu sans objets PHP, constantes ni balises personnalisées, avec une
    profondeur et un nombre de nœuds bornés.
  - Droits : export et aperçu avec le droit de modifier la configuration du plugin ; l'application
    exige aussi les droits de modifier la configuration générale de GLPI et les registres
    sensibles, comme les écrans des réglages concernés.
