### Added

- **« Mes politiques » : catalogue par type** (issue #1783, mesure A.5.1). Chaque politique reçoit
  un type sur sa fiche (sécurité de l'information, protection des données personnelles, santé et
  sécurité au travail, ressources humaines, qualité, environnement, gouvernance). La liste se règle
  dans la configuration du plugin, onglet Personnes : types par défaut à cocher, plus vos propres
  types, un par ligne. Dans « Mes politiques », les politiques sont regroupées par type, avec un
  filtre « Type de politique » qui indique le nombre de politiques de chaque type. Une procédure
  d'exploitation sans type rejoint le groupe des procédures, avec son domaine.
- **« Mes politiques » : recherche dans le texte** (issue #1783). La recherche porte aussi sur le
  texte approuvé en vigueur, sans tenir compte des majuscules ni des accents. Les politiques
  trouvées par leur code ou leur nom passent en premier ; pour les autres, un extrait montre le
  passage trouvé, le terme surligné. Le public est toujours appliqué avant la recherche : une
  politique qui ne vous est pas destinée n'apparaît ni dans les résultats, ni dans les compteurs,
  ni dans les suggestions, même en cherchant un mot de son texte.
- **Classification de confidentialité des politiques** (issue #1783, mesure A.5.12). Sur la fiche :
  publique (visible dans « Mes politiques » par toute personne connectée de l'entité, même sans
  diffusion, avec la mention « Pour information »), interne (destinataires de la diffusion en
  vigueur) ou restreinte (destinataires, responsable de la politique et personnes qui peuvent
  modifier les politiques). Toutes les politiques existantes sont internes : rien ne change tant
  que vous ne modifiez pas ce réglage. Les documents de la politique suivent la même règle.
- **Journal de consultation facultatif** (issue #1783). Case « Journaliser les consultations » sur
  la fiche d'une politique, décochée par défaut. Cochée, la politique s'ouvre dans « Mes
  politiques » par sa propre page de lecture, qui enregistre qui l'a ouverte, quand et quelle
  version (ainsi que le téléchargement de ses documents) ; le lecteur en est prévenu. Le journal se
  lit dans l'onglet « Journal de consultation » de la politique, réservé aux personnes qui peuvent
  modifier les politiques. Ce sont des données personnelles : rien n'est enregistré tant que la
  case est décochée, et le journal est supprimé avec la politique.
