### Link two frameworks directly with a correspondence table

When you follow several frameworks (NIS2 and the NIST CSF, ISO 9001 and NIS2, a group framework you
imported ({{step:0580-import-custom-framework}}) and a built-in one), going through ISO 27001
Annex A to link them loses precision. A correspondence table links the requirements of the two
frameworks directly.

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Correspondences between
   frameworks** frame. The frameworks offered follow the enabled frameworks and the active
   standards ({{step:0870-normes-actives}}).
2. Prepare a CSV file with one pair of requirements per line and the columns `source_code` (code
   in the source framework, for example `21.2.a` for NIS2), `target_code` (code in the target
   framework, for example `GV.RM-01` for the NIST CSF), `relationship` and `comment` (optional).
   The relationship is `equivalent`, `subset` (the source requirement is covered by the target
   one), `superset` (it covers the target one), `partial`, or empty if the table does not say.
3. If you start from a published table, download it from its publisher, for example the NIST OLIR
   programme (https://csrc.nist.gov/projects/olir) or the ENISA technical implementation guidance
   of Implementing Regulation (EU) 2024/2690
   (https://www.enisa.europa.eu/publications/nis2-technical-implementation-guidance), and check
   its licence. The plugin ships none.
4. In **Import a correspondence table**, give a name, choose the **Source framework** and the
   **Target framework**, fill in the **Source of the table** and its **Licence**, choose the file
   and click **Analyse the file**. Nothing is saved yet.
5. The analysis shows the rejected lines (requirement unknown in the framework, unknown
   relationship, duplicate pair) and the pairs read. When the plugin does not know the list of
   requirements of a framework (a management-system standard for example), a warning says that the
   codes are kept as written. Click **Confirm the import**.
6. Look-ups are done in the plugin menu, **Regulations > Correspondences between frameworks** (the
   settings frame also links to it). In **Correspondences of a requirement**, choose a framework,
   type a requirement code and click **Search**: every table that contains this requirement is
   shown, in both directions, with the relationship seen from the requirement you searched. The
   code may be typed in lower case.
7. The **Imported correspondence tables** list gives the number of pairs, the source and the
   licence of each table; click its name to read its pairs. Tables are deleted in the settings;
   import and deletion are written to the audit log.
