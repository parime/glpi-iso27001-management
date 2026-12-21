### Fixed

- **Groupe d'accès à tous les audits sans ISO/IEC 27001** (issue #1671). Avec des normes actives
  sans ISO/IEC 27001 (par exemple ISO 9001 seule), le rôle RSSI n'est pas proposé dans les rôles du
  système de management, et le groupe qui lit les documents de tous les audits internes ne pouvait
  plus être choisi : le lien de l'encadré **Audits internes** menait à un réglage absent. Ce groupe
  se choisit maintenant directement dans l'encadré **Audits internes** (onglet **Contrôles, audits
  et preuves**), avec le droit de modifier la configuration du plugin. Même réglage
  (`ciso_groups_id`) : avec ISO/IEC 27001 active, rien ne change (choix dans le rôle RSSI, lien
  conservé) et le groupe déjà choisi est gardé.
