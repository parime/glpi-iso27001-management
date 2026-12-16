### Control nonconforming products and services (ISO 9001)

With ISO 9001 active, the **Quality (ISO 9001)** section of the GRC menu has a **Nonconforming
outputs** page (clause 8.7 of the standard): a product delivered or a service provided that does not
meet the requirements is recorded, then an authorised person decides what to do with it, so that it
is neither used nor delivered by mistake.

1. You need the **Quality, ISO 9001** right and access to the ISO 9001 standard (see
   {{step:0890-equipements-de-mesure}}). The people authorised to decide have both rights in the
   entity of the output.
2. Click **Record a nonconforming output**. Give the **product or service** (for example "Delivery of
   20 configured laptops"), if needed the software, application, asset or contract of GLPI concerned,
   the **detection date**, who detected it, the **quantity or batch** and a description. Choose the
   **person authorised to decide**: they receive the **Decision expected on a nonconforming output**
   notification.
3. The authorised person records the **decision** (rework or correction, concession or acceptance by
   the customer, scrap, return or recall, other), its date, its **justification** and whether the
   **customer was informed**, then sets the status to **Decided**. A concession or another decision
   must be justified; a concession or a recall requires the customer to be informed.
4. Once the output is treated, set it to **Closed**. An output cannot be closed without a decision.
5. If the cause must be analysed, click **Create the nonconformity**: it is attached to ISO 9001,
   with clause 8.7, and its corrective action is followed in the nonconformity register. You can also
   link an existing nonconformity.

On the **Calibration** tab of an asset, a calibration **Not conforming** offers **Open a nonconforming
output**, prefilled, to check the measurements made with the equipment since its last conforming
calibration. The list shows a counter per status; its filters (status, decision) and its CSV and PDF
exports are those of GLPI. The **Open nonconforming outputs** card can be added to the dashboard.
Nothing changes automatically: the status is always chosen by the user.
