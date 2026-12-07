### Added

- **Surface d'attaque externe en mode passif** (issue #856, mesures A.5.9, A.8.20 et A.8.22). Nouvel
  écran **Parc > Sécurité du parc**, groupe **Sauvegardes et réseau**, onglet **Surface d'attaque
  externe** : les sous-domaines de vos domaines trouvés dans les journaux publics de transparence des
  certificats (service public et gratuit crt.sh, seul le nom de domaine est envoyé, User-Agent
  générique, délai d'attente et budget par exécution de la tâche automatique, service lent ou
  indisponible signalé), comparés à l'inventaire de GLPI (ordinateurs, matériels réseau, applications,
  enregistrements des domaines, certificats), aux flux « publié sur Internet » de la matrice des flux,
  aux routes Traefik de l'Inventaire Docker (s'il est installé) et aux sondes Uptime Kuma. Un nom
  inconnu de l'inventaire est signalé ; sur clic, on déclare l'application ou la publication, ou on
  marque le nom comme revu. Import facultatif d'un export **Shodan** (fichier de bannières, `.json` ou
  `.json.gz`) ou **Censys** (enregistrements d'hôtes JSON) déjà réalisé par l'équipe : GLPI
  n'interroge jamais ces services ; taille plafonnée, JSON strict, import rejouable sans doublon.
  Preuve sur les mesures A.5.9, A.8.20 et A.8.22. Désactivé par défaut : l'interrupteur, les domaines
  surveillés (activés un par un) et le budget de la tâche automatique sont dans **Configuration >
  Plugins > GRC Manager**, onglet **Connecteurs**. Le nouvel onglet apparaît à la connexion suivante.
