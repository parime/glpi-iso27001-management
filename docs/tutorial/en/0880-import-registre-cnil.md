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

#### Take over the register kept in another plugin

If your record is kept in the **DPO Register** (dporegister) or **GDPR Records of Processing
Activities** (gdprropa) plugin, the same page takes it over without a file: in **Take over the
register of another plugin**, choose the entity and the plugin, then **Show the differences**. You
also need the read right of that plugin. Its tables are only read, never modified.

The processing activities of the entity (not in the trash) are taken over with their purpose, legal
bases, data categories (sensitive ones included), retention periods, recipients, transfers outside
the EU, categories of data subjects, security measures and joint controllers, as well as the linked
software and suppliers, and the DPO, the representative and the company name of the entity. A
category without an equivalent in GRC is filed under **Other**, its name staying in the data
details.
