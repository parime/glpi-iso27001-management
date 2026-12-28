### Added

- **Usages d'IA repérés sur le parc** (issue #1825). Nouvelle page Réglementations > Usages d'IA
  repérés, après le registre des systèmes d'IA : les logiciels inventoriés par GLPI sont comparés à
  un catalogue d'outils d'IA connus (assistants, agents, serveurs MCP, modèles locaux), puis au
  registre des systèmes d'IA et aux applications approuvées. Pour chaque outil trouvé : statut
  (déclaré, refusé mais installé, non déclaré), postes et utilisateurs concernés, plus ancienne
  installation connue et dernier inventaire. Actions proposées, jamais automatiques : inscrire
  l'outil au registre des systèmes d'IA (fiche pré-remplie), l'approuver ou le refuser comme
  application, ouvrir un ticket (un par outil et par entité tant qu'il reste ouvert, attribué au
  responsable de la fiche du registre s'il y en a un). Le catalogue livré (une vingtaine d'outils)
  se modifie dans la configuration du plugin, onglet Parc, cadre « Outils d'IA connus » ; « Rétablir
  le catalogue livré » rajoute les outils manquants sans toucher aux autres. Carte « Usages d'IA non
  déclarés » du tableau de bord, encadré d'alerte sur le registre des systèmes d'IA, et lien depuis
  l'article 26 de l'AI Act et le groupe A.4 d'ISO/IEC 42001 dans l'évaluation des référentiels. Rien
  n'est envoyé hors de GLPI ; droits du registre des systèmes d'IA et lecture des logiciels, postes et
  utilisateurs avec la lecture des ordinateurs, entités de la session et parc actif.
