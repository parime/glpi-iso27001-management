### Added

- **Référence énergétique normalisée** (issue #1902, ISO 50001, exigences 6.4, 6.5 et 9.1.1). Nouvel
  onglet « Référence normalisée » sur la fiche d'un indicateur de performance énergétique : une à trois
  variables pertinentes (degrés-jours, production, occupation), leurs valeurs mensuelles saisies ou
  importées d'un fichier CSV (simulation d'abord), et le calcul, dans le plugin, de la consommation
  attendue par régression linéaire sur la période de référence de l'indicateur. L'équation, le R², le
  nombre de mois et une phrase simple sont affichés pour chaque combinaison de variables. Trop peu de
  mois, variable constante, variables liées entre elles, relevé manquant ou mois hors de la plage
  observée : le plugin dit pourquoi le calcul n'est pas possible ou est fragile, au lieu d'un chiffre
  trompeur. Une personne valide la référence, qui est alors figée et versionnée (motif obligatoire si
  elle est fragile). Les mois suivants sont comparés à la consommation attendue : courbe, amélioration en
  kWh et en pourcentage par année. Une alerte demande la revue de la référence quand les données, la
  période, l'usage ou les compteurs ont changé, quand trop de mois sortent de la plage ou après un
  changement majeur signalé. La page « Exigences d'ISO 50001 » compte les indicateurs qui ont une
  référence validée. Seuil de R² réglable dans Configuration > Plugins > GRC Manager, onglet Mesures,
  audits et preuves. La référence simple reste possible et aucune valeur enregistrée ne change.
