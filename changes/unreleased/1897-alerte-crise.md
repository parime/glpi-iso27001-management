### Added

- **Alerte de crise avec accusé de réception et appel en cascade des suppléants** (issue #1897,
  ISO 22301 8.4.3, mesure A.5.29). Depuis la cellule de crise, un exercice ou un plan de continuité,
  bouton « Préparer une alerte » : modèle de message, personnes et groupes de sa liste de diffusion
  avec leurs suppléants (et responsable, cellule de crise et astreinte du plan), vérification puis
  confirmation. Chaque personne reçoit un courriel de GLPI, se connecte et répond « reçu »,
  « disponible » ou « indisponible », depuis le lien ou Mon espace GRC. Si personne ne confirme dans le
  délai réglé, le suppléant est appelé, d'un clic ou par la tâche automatique si la suite automatique a
  été demandée au lancement ; chaque personne n'est appelée qu'une fois et l'alerte s'arrête à tout
  moment, au plus tard après 24 heures. Le suivi montre les réponses, les délais et, pour qui gère la
  crise, les numéros des fiches GLPI. Le délai de mobilisation figure dans le rapport d'exercice et le
  journal de crise. Un exercice est annoncé dans l'objet et en tête de chaque message. Le courriel ne
  contient aucun jeton de réponse ni numéro ; chaque étape est au journal d'audit. GLPI n'envoie ni SMS
  ni appel téléphonique. Désactivé par défaut : Configuration > Plugins > GRC Manager, onglet Risques et
  incidents.
