### Added

- **Canal de signalement anonyme (alerte éthique et sécurité)** (issue #1441, mesure A.6.8,
  directive (UE) 2019/1937). Une page publique servie par GLPI, sans compte, permet à toute personne
  de signaler un manquement (sécurité de l'information, fraude, corruption, harcèlement, données
  personnelles, sécurité des personnes) sans donner son nom. L'auteur reçoit un **code de suivi**
  aléatoire (160 bits), montré une seule fois, pour lire les réponses et écrire de nouveau ; seule
  son empreinte est gardée et il ne passe jamais dans une adresse. Rien ne désigne l'auteur : ni
  adresse IP, ni navigateur, ni cookie, ni session ou compte GLPI, ni historique ; aucune pièce
  jointe (leurs propriétés peuvent révéler l'auteur) ; la réception et les messages de l'auteur ne
  gardent que le jour, jamais l'heure, pour ne pas être rapprochés des journaux du serveur web. Débit limité par heure sans adresse IP en
  clair (compteur global et empreinte salée dont le sel est effacé chaque heure), tailles maximales,
  jeton CSRF. Désactivé par défaut : **Configuration > Plugins > GRC Manager**, onglet **Général**,
  bloc **Canal d'alerte anonyme** (entité qui reçoit les signalements, texte d'accueil, adresse à
  communiquer, avertissement sur les journaux du serveur web).
- **Registre des signalements d'alerte** : **GRC > Organisation du SMSI > Signalements d'alerte**,
  réservé à un **droit dédié** accordé à aucun profil par défaut (pas même Super-Admin), limité aux
  entités de la session. Badges des délais de la directive : accusé de réception sous 7 jours,
  retour d'information sous 3 mois, à l'heure, proches ou dépassés. Accuser réception, répondre,
  clore avec son issue, supprimer un signalement clos ; chaque consultation et action est tracée au
  nom du gestionnaire. Sur clic, un signalement devient un **incident de sécurité** ou un **risque**,
  avec un texte relu et expurgable avant la création. Les gestionnaires sont prévenus par un
  courriel interne (file d'envoi de GLPI) qui ne contient que le numéro, l'échéance et un lien.
