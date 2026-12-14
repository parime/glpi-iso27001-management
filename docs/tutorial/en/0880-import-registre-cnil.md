### Import a record of processing activities filled in the CNIL template

Do you already keep your record in the **simplified record template** of the French data
protection authority (CNIL) (`registre-traitement-simplifie.ods`, file of 18/02/2020, page
[RGPD : le registre des activités de traitement](https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement))?
GRC Manager takes it over without retyping. You need the right to **update** the record of
processing activities.

1. Open **GRC > Privacy (GDPR) > Record of processing activities** and click **Import a register
   in the CNIL format**.
2. Choose the **entity** that receives the processing activities, then the file. Only the
   OpenDocument format (`.ods`, 5 MB at most) is accepted: from Excel, use **File > Save as >
   OpenDocument Spreadsheet**. A file made with **Export in the CNIL format (ODS)** works too.
3. Click **Show the differences**. Nothing is changed yet: each processing activity of the file is shown with
   its status (**New**, **To complete**, **Identical** or **Not allowed**) and, field by field, the
   old and the new value. The contact details of the controller, the representative and the DPO
   are shown at the top of the preview.
4. Untick the lines to skip, then click **Apply the ticked lines**. The summary gives the
   activities created and updated; the import is written to the audit log.

What is taken over: the list of processing activities (name, reference, purposes) and each filled
record sheet (main purpose and sub-purposes, joint controllers, data categories with their
description and retention period, sensitive data, categories of data subjects, recipients,
security measures, transfers outside the EU with the countries, the type of safeguards and their
documentation). The CNIL example lines and example sheet are skipped.

Rules to know:

- a processing activity already exists in the entity when it has the same reference (otherwise the
  same name): it is completed, never emptied, since an empty field of the file changes nothing;
- a data category is only kept when its description or retention period is filled in, as in the
  template;
- a category of data subjects unknown to GRC is filed under **Other**;
- the file is checked before reading (size, type, content) and is never stored.
