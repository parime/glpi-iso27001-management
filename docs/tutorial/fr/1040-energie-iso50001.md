### Piloter l'énergie avec ISO 50001

Activez d'abord la norme : configuration du plugin, onglet **Général**, encadré **Normes actives**,
cochez **ISO 50001 : énergie**. Donnez ensuite aux profils concernés l'accès à la norme et le droit
de la rubrique **Énergie** (onglet **GRC Manager** des profils). La rubrique **Énergie (ISO 50001)**
apparaît alors dans le menu GRC.

1. Ouvrez **Usages énergétiques significatifs** et cliquez sur **Ajouter un usage énergétique**.
   Notez par exemple « Salle serveurs principale », l'énergie (électricité), le type d'usage, une
   estimation de la consommation annuelle en kWh (factures, relevés, puissance multipliée par les
   heures de marche) et le lieu de GLPI.
2. Cochez **Usage énergétique significatif** si l'usage pèse lourd dans la consommation ou peut être
   nettement amélioré, et dites pourquoi. Décrivez les variables qui font varier la consommation
   (température extérieure, production, occupation) et les personnes dont le travail influe dessus.
   Notez la date de la revue : la prochaine est calculée (12 mois par défaut).
3. Depuis la fiche de l'usage, **Suivre cet usage avec un indicateur** ouvre un indicateur de
   performance énergétique déjà rattaché. Donnez l'unité (kWh, kWh par m2, kWh par unité produite),
   la **situation de référence** (valeur et période, souvent une année complète), la façon de
   normaliser les valeurs, la cible et son échéance, et la source des données.
4. À chaque mesure, remplacez la **dernière valeur** et sa date : l'évolution et l'écart à la
   référence s'affichent en haut de la fiche, et la valeur s'ajoute aux mesures de l'objectif lié.
5. **Prévoir une action pour cet usage** (ou **Prévoir une action pour l'améliorer** depuis un
   indicateur) crée une action du plan d'action énergie : responsable, échéance, gain attendu en kWh
   par an et façon de vérifier le résultat. Une fois l'action faite, notez le gain constaté.
6. La page **Exigences d'ISO 50001** résume les articles 4 à 10 avec nos mots et mène à l'écran qui
   aide à répondre à chacun. Elle rappelle aussi l'obligation de la [directive (UE) 2023/1791,
   article 11](https://eur-lex.europa.eu/eli/dir/2023/1791/oj) : un système de management de
   l'énergie au-delà de 85 TJ de consommation annuelle moyenne, au plus tard le 11 octobre 2027.

Si une revue n'est pas faite, une cible manquée ou une action en retard, **Créer la non-conformité**
la rattache à ISO 50001. Les cartes **Usages énergétiques significatifs**, **Indicateurs énergétiques
à mesurer** et **Actions énergie en retard** peuvent être ajoutées au tableau de bord.
