### Answering the security questionnaires of your customers

Your customers send you security questionnaires that look alike. The library keeps one validated
answer per subject, linked to your controls, policies and evidence, and suggests it for each
question of a new questionnaire.

1. Open GRC > **Policies and procedures** > **Questionnaire answers**, then **Add an answer**.
   Fictitious example: subject "Encryption of data at rest", typical question "Is customer data
   encrypted at rest?", answer text, keywords "encryption, at rest, AES".
2. Link the answer to the controls of the SoA, the policies and the evidence that support it, then
   set its status to **Validated**: the person, the date and the next review are recorded. Changing
   the text creates a new version (**Versions** tab) that must be validated again.
3. Expired evidence (linked to the answer, or to a linked control or policy) is flagged on the
   sheet and in the **Answers to check** box: renew it before answering.
4. Click **Customer questionnaires**, then **Add a customer questionnaire**: name, type of customer
   (a supplier or an entity of GLPI) and dates.
5. In the **Questions** tab, import the file of the customer saved as CSV from your spreadsheet;
   check the columns found in the preview, then import. A new version of the file updates the
   questions without duplicates.
6. Click **Answer the questions**: for each question, the validated answers whose words match are
   suggested, best first. Choose one (its text is copied) or write your own, complete it if needed
   and save each page.
7. Click **Export the completed questionnaire (CSV)** and send the file to your customer. The sheet
   of the supplier or of the entity keeps the history of its questionnaires.
