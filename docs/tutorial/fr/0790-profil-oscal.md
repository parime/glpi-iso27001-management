### Appliquer un profil OSCAL (ligne de base) à un référentiel importé

Un profil OSCAL dit quelles mesures d'un catalogue sont retenues et comment leurs paramètres sont
fixés : par exemple les lignes de base LOW, MODERATE et HIGH que le NIST publie pour le catalogue
SP 800-53. Il s'applique à un référentiel déjà importé depuis son catalogue ({{step:0780-import-oscal}}).

1. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, bloc **Appliquer un
   profil OSCAL**.
2. Choisissez le référentiel concerné et le fichier du profil (`.json`, `.xml` ou `.yaml`), puis
   cliquez sur **Analyser le profil**. Le profil est d'abord contrôlé par rapport au schéma officiel du
   NIST : un profil non conforme est refusé et rien n'est enregistré.
   Si le profil en importe d'autres (une ligne de base adaptée à partir d'une ligne de base du NIST,
   par exemple), sélectionnez-les ensemble dans le même champ : ils sont reconnus par leur nom de
   fichier, même publiés dans un autre des trois formats. Aucune adresse citée par le profil n'est
   ouverte ; le catalogue est le référentiel choisi. Un profil qui s'importe lui-même est refusé.
3. L'aperçu montre, pour chaque exigence, si elle est **retenue** ou **exclue**, le statut proposé et
   les paramètres fixés par le profil. Une exigence exclue et pas encore évaluée est proposée « Non
   applicable », avec le badge **Justification à écrire**. Une exigence déjà évaluée garde son statut,
   et une justification déjà écrite n'est jamais remplacée. Les mesures du profil absentes du
   référentiel et les modifications de texte du profil sont listées comme ignorées. Sous les badges,
   **Imports du profil** montre ce que désigne chaque import : un profil envoyé, ou le catalogue
   (le référentiel choisi).
4. Cliquez sur **Appliquer le profil**. L'application est tracée dans le journal d'audit.

Sur la fiche du référentiel (**Réglementations**), le profil appliqué s'affiche sous le titre, chaque
exigence porte son badge **Retenue par le profil** ou **Exclue par le profil** et les paramètres fixés.
Écrivez la justification des exclusions dans la colonne **Commentaire**, comme dans une Déclaration
d'applicabilité : l'auditeur y retrouve pourquoi chaque mesure a été écartée.
