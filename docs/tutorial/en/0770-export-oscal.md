### Share the SoA with another GRC tool (OSCAL export, clause 7.5)

OSCAL is the open exchange format published by NIST: other GRC, audit or certification tools can
read it. The plugin exports its control catalogue, your Statement of Applicability and the results of
your effectiveness tests in OSCAL.

1. Open **GRC > Security controls (SoA)**. At the top of the list of controls, click **Export to
   OSCAL** and choose the file you need:
   - **Control catalogue**: the Annex A controls and those of the enabled frameworks, with their codes
     and titles (never the text of the standards);
   - **Selected controls**: the applicable controls of your SoA (OSCAL profile);
   - **Statement of Applicability**: for each control, its applicability, justification,
     implementation status, reasons for selection and exclusion details (OSCAL system security plan).
2. The same button is on the **SoA scoping** tab.
3. Open the **Effectiveness tests** tab and click **Export to OSCAL** > **Effectiveness test
   results**: one observation per test and one finding per tested control, based on its latest test.

The files cover the SoA of the active entity. For another tool to link the three SoA files, keep them
together in the same folder without renaming them. Each export is recorded in the audit log.
