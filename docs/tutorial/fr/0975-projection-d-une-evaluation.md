### Projeter une évaluation sur un autre référentiel

Une fois une table de correspondance importée ({{step:0970-correspondances-entre-referentiels}}),
l'évaluation d'un référentiel peut être lue dans un autre : par exemple l'état de vos mesures ISO 27001
vu depuis NIS2, ou depuis le référentiel de sécurité de votre groupe.

1. Ouvrez **Réglementations > Correspondances entre référentiels**, cadre **Projeter une évaluation
   sur un autre référentiel**.
2. Dans **Évaluation de**, choisissez la source : ISO 27001 (Déclaration d'applicabilité de l'entité
   active, avec ses preuves) ou un référentiel personnalisé (son auto-évaluation). Les autres
   référentiels intégrés n'ont pas d'évaluation propre : leur état se lit déjà dans **Évaluation par
   référentiel**. Dans **Projetée sur**, choisissez la cible, puis cliquez sur **Aperçu**.
3. Les badges comptent les exigences de la cible par niveau déduit. Une exigence est **satisfaite**
   seulement si une exigence source qui la couvre entièrement (équivalente, ou plus large) est mise
   en œuvre ; elle est **partiellement satisfaite** si une exigence reliée est faite ou en cours sans
   la couvrir entièrement. La colonne **Déduit de** donne, pour chaque exigence, les exigences source,
   leur relation, leur état et la table utilisée ; **Sans correspondance** signale les exigences
   qu'aucune table ne relie. L'aperçu ne modifie rien.
4. Si la cible est un référentiel personnalisé que vous pouvez modifier, cochez les exigences à
   remplir (seules celles pas encore évaluées peuvent l'être) et cliquez sur **Recopier les niveaux
   cochés dans l'évaluation**. Une évaluation existante n'est jamais remplacée ; le commentaire de
   chaque exigence recopiée cite la source, et la copie est inscrite au journal d'audit.
