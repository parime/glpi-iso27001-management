### Documentation

- **Message d'erreur du webhook sur les suivis d'incident** (issue #1939). Avec un webhook de GLPI actif sur
  les suivis ou les solutions, GLPI affiche une erreur quand on en ajoute, modifie ou supprime un sur un
  incident de sécurité : l'élément est enregistré, seul le webhook ne part pas. Le défaut est dans GLPI et
  GRC Manager ne peut pas l'éviter proprement. L'aide de la page Incidents de sécurité et le tutoriel
  l'expliquent et disent comment l'éviter.
