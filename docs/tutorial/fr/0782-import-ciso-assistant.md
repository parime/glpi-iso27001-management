### Importer une bibliothèque CISO Assistant comme référentiel personnalisé

L'outil libre CISO Assistant publie plusieurs centaines de bibliothèques de référentiels au format
YAML (CyFun, BSI C5, IEC 62443, CMMC, Essential Eight, NIST CSF...). Un fichier que vous avez
récupéré vous-même s'importe sans conversion. Le plugin ne télécharge et n'embarque aucune
bibliothèque.

1. Récupérez le fichier `.yaml` du référentiel dans le dépôt public de CISO Assistant
   (https://github.com/intuitem/ciso-assistant-community/tree/main/backend/library/libraries) et
   lisez sa licence (champ `copyright` en tête du fichier). Certaines bibliothèques reprennent le
   texte de normes protégées (ISO, IEC...) : vous devez avoir le droit d'utiliser ce contenu.
2. Ouvrez **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, cadre **Créer ou
   importer un référentiel personnalisé**. Choisissez le fichier dans **Fichier CSV, OSCAL ou CISO
   Assistant** (5 Mo au plus). Le nom et la version peuvent rester vides : ils sont repris de la
   bibliothèque.
3. Facultatif : dans **Correspondance CISO Assistant vers ISO/IEC 27001:2022**, ajoutez le fichier
   de correspondance de la même bibliothèque vers ISO 27001:2022 (par exemple
   `mapping-nist-csf-2.0-to-iso27001-2022.yaml`) : les exigences sont reliées aux mesures de
   l'Annexe A, ce qui donne leur taux de conformité.
4. Cliquez sur **Analyser le fichier**. L'aperçu montre l'éditeur, la date de publication, la
   **licence et le copyright** de la bibliothèque, le nombre de sections reprises comme thèmes et ce
   qui n'est pas importé faute d'équivalent (matrices de risque, menaces, mesures de référence,
   groupes de mise en œuvre, questions). Chaque nœud évaluable devient une exigence : sa référence
   comme code, son intitulé et sa description, dans votre langue quand la bibliothèque la traduit.
5. Cliquez sur **Confirmer l'import**. La licence reste affichée sur la fiche du référentiel.

Pour une nouvelle version de la bibliothèque, cliquez sur **Nouvelle version** en face du
référentiel : les exigences sont rapprochées par code, sans doublon. Une table de correspondance
CISO Assistant entre deux référentiels du plugin s'importe dans le cadre **Correspondances entre
référentiels** ({{step:0970-correspondances-entre-referentiels}}).
