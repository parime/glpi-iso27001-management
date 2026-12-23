### Added

- **Connecteur SentinelOne : plusieurs sites** (issue #1797, mesures A.8.7, A.8.8 et A.8.16).
  L'onglet Connecteurs de la configuration accepte plusieurs connexions SentinelOne, chacune avec
  le nom du site, l'adresse de sa console, sa propre clé d'API (chiffrée avec la clé de GLPI, jamais
  réaffichée ni journalisée), l'entité GLPI de ses alertes sans ordinateur reconnu et son
  interrupteur. Chaque connexion a son bouton « Tester la connexion », l'état de ses droits, la date
  et l'état de sa dernière lecture, et peut être modifiée ou supprimée. La tâche automatique lit
  chaque connexion active à son tour : une connexion en échec (clé refusée, console injoignable,
  erreur inattendue) est notée dans son bilan et n'empêche pas la lecture des autres. Agents,
  vulnérabilités et alertes gardent leur site : une liste complète d'un site ne retire que ses
  propres lignes. Dans Vulnérabilités du parc, un filtre « Site SentinelOne » apparaît dès deux
  connexions. La criticité minimale et le délai d'attente restent communs à toutes les connexions.

### Changed

- **SentinelOne : reprise de la configuration actuelle** (issue #1797). À la mise à jour, la
  console, le jeton, l'entité, l'interrupteur et la reprise des lectures déjà enregistrés deviennent
  la première connexion, et les agents, vulnérabilités et alertes déjà lus lui sont rattachés.
  Rien n'est à ressaisir ; l'ancien jeton n'est plus gardé qu'à un seul endroit.
