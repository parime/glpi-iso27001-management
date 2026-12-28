### Added

- **Classification guidée des incidents TIC majeurs DORA** (issue #1894). Quand le référentiel DORA est
  activé, l'incident de sécurité a un onglet « Classification DORA ». L'équipe répond à des questions
  simples ; GRC compare les réponses aux critères et aux seuils du règlement délégué (UE) 2024/1772
  (services critiques, clients et transactions, réputation, durée, étendue géographique, données, coûts,
  incidents récurrents) et propose « majeur », « non majeur » ou « impossible de conclure », avec
  l'article et l'état de chaque condition. Une réponse manquante reste « inconnue », jamais « non ».
  La personne décide et motive ; sa décision coche ou décoche la case « Incident TIC majeur (DORA) » et
  en fixe la date, dont partent les délais existants. Chaque évaluation et chaque décision restent dans
  l'historique et la dernière figure au rapport post-incident.
- **Contenu des notifications DORA** (issue #1894) : notification initiale, rapports intermédiaire et
  final, reclassement en non majeur et notification volontaire d'une cybermenace importante, préremplis
  depuis l'incident selon les modèles du règlement d'exécution (UE) 2025/302, en CSV et en PDF, avec les
  champs restant à compléter. Rien n'est envoyé à une autorité.
- Seuils internes plus stricts que le règlement, en option, dans la page du plugin, onglet des risques et
  incidents, cadre « Classification des incidents TIC (DORA) » : ils ajoutent une alerte, sans changer la
  proposition tirée du texte.
