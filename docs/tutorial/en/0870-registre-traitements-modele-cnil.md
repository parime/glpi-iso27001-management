### Keep the record of processing activities in the CNIL template format (GDPR, article 30)

The French data protection authority (CNIL) provides a record template: the **simplified record
template** (`registre-traitement-simplifie.ods`, file of 18/02/2020), to download from its page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement).
GRC Manager exports your record with the same tabs, rows and columns.

1. Open **Setup > Plugins > GRC Manager**, **People and policies** tab, frame **Record of processing
   activities: controller, representative and DPO**. It is shown only with the right of the record
   of processing activities; changing it requires the right to update this record.
2. Choose the entity, then click **Show this entity**. Fill in the **controller**, the **data
   protection officer** (with their company if external) and, only if the controller is established
   outside the European Union, its **representative**. Save. An entity without its own details uses
   those of its nearest parent entity (badge **From a parent entity**).
3. In each record (**GRC > Privacy (GDPR) > Record of processing activities**), fill in the
   **sub-purposes** if needed (one per line) and, for a transfer outside the EU, the
   **documentation of the transfer safeguards** (contract, appendix).
4. On the list of the record, click **Export in the CNIL format (ODS)**. The workbook contains:
   - the **List of processing activities** tab: your contact details, those of the representative
     and of the DPO, then one row per processing activity (name, reference, dates the record was
     created and updated, purposes, sensitive data yes or no);
   - one **record of the processing activity** per processing: description, actors, main purpose
     and sub-purposes, categories of data with their retention period, sensitive data, data
     subjects, recipients, security measures (text of the record and linked SoA controls) and
     transfers outside the EU;
   - the **About this file** tab, which cites the template followed and the date of the export.

The file opens in LibreOffice Calc, Excel or any spreadsheet. The **Export PDF** now shows the same
contact details at the top of the document. Each export is written to the audit log and to
**Administration > Logs**. Only the records of your entities are exported, and a linked item you
cannot read is not named.

Mapping with the template: the social security number, filed under sensitive data in the GRC
record, appears among the categories of data as in the template; the retention period of the record
is repeated on each category; the type of recipient is left empty (the recipients of the record go
to the "Further details" column).
