### Import a correspondence table published in the OSCAL format

Some publishers release their correspondence tables in the NIST OSCAL Control Mapping format
(`mapping-collection` object) rather than as a spreadsheet. The same block as for CSV
({{step:0970-correspondances-entre-referentiels}}) imports them without any conversion.

1. Download the table from its publisher, as a JSON, XML or YAML file, and check its licence. The
   file must not exceed 2 MB. NIST publishes the description of the format:
   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/
2. If one of the two frameworks is an OSCAL catalog, import it first as a custom framework
   ({{step:0580-import-custom-framework}}): its controls keep their OSCAL identifier, so that
   `ac-2.1` is recognised as the control `AC-02(01)`.
3. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Correspondences between
   frameworks** block. Name the table and choose the **Source framework** and the **Target
   framework**: the catalog addresses written in the file are never opened, you say which frameworks
   of the plugin they stand for.
4. Choose the file in **CSV or OSCAL file** and click **Analyse the file**. If the **Source of the
   table** is empty, the title of the OSCAL document is used.
5. The file is checked against the official OSCAL 1.2.3 schema: a file that does not comply is
   refused as a whole, with the reason. An XML file that declares a DOCTYPE or entities is refused.
6. The analysis lists the rejected entries, identified by their number (**OSCAL entry**):
   `no-relationship`, a part of the text of a control (`statement`) instead of a whole control, an
   unknown relationship or one from another vocabulary, a requirement unknown in the framework. The
   relationships `equal-to` and `equivalent-to` become "equivalent", `subset-of` "covered by the
   other one", `superset-of` "covers the other one" and `intersects-with` "partial overlap".
7. Click **Confirm the import**. The table can then be read in **Regulations > Correspondences
   between frameworks**, like a table imported from CSV.
