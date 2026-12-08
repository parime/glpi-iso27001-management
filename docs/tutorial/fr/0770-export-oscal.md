### Échanger la SoA avec un autre outil de GRC (export OSCAL, clause 7.5)

OSCAL est le format d'échange ouvert publié par le NIST : d'autres outils de GRC, d'audit ou de
certification savent le lire. Le plugin exporte en OSCAL son catalogue de mesures, votre déclaration
d'applicabilité et les résultats de vos tests d'efficacité.

1. Ouvrez **GRC > Mesures de sécurité (SoA)**. En haut de la liste des mesures, cliquez sur **Exporter en
   OSCAL** et choisissez le fichier voulu :
   - **Catalogue des mesures** : les mesures de l'Annexe A et celles des référentiels activés, avec
     leurs codes et intitulés (jamais le texte des normes) ;
   - **Mesures retenues** : la liste des mesures applicables de votre SoA (profil OSCAL) ;
   - **Déclaration d'Applicabilité** : pour chaque mesure, l'applicabilité, la justification, l'état
     de mise en œuvre, les motifs de sélection et le détail des exclusions (plan de sécurité du
     système OSCAL).
2. Le même bouton est sur l'onglet **Cadrage de la SoA**.
3. Ouvrez l'onglet **Tests d'efficacité** et cliquez sur **Exporter en OSCAL** > **Résultats des tests
   d'efficacité** : une observation par test et un constat par mesure testée, d'après son dernier test.

Les fichiers concernent la SoA de l'entité active. Pour qu'un autre outil relie les trois fichiers de
la SoA, gardez-les ensemble dans le même dossier, sans les renommer. Chaque export est tracé dans le
journal d'audit.
