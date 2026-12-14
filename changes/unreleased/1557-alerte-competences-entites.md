### Security

- **Alerte des écarts de compétence limitée aux destinataires qui lisent toutes les entités citées**
  (issue #1557). L'alerte de la tâche planifiée cite des personnes de plusieurs entités ; elle
  partait à tout destinataire qui avait les droits « Personnes et sensibilisation » et lecture des
  utilisateurs dans une seule sous-entité. Chaque écart enregistre désormais les entités des
  fonctions qui exigent la compétence, et le destinataire doit avoir ces droits dans chacune d'elles.
  Une alerte enregistrée avant cette version exige ces droits dans toutes les entités.
