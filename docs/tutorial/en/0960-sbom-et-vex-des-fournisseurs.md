### Receive the SBOM and VEX of your suppliers and match them with your inventory (controls A.5.21 and A.8.8)

Vendors and integrators increasingly deliver the software bill of materials (SBOM) of their
products, and VEX documents that say which vulnerabilities of their components really affect you.
GRC keeps them on the supplier's record, in the same tab as for your own products
({{step:0472-sbom-and-vex-of-your-products}}).

1. Open the supplier in **Management > Suppliers**, **SBOM and VEX** tab.
2. In **Import an SBOM**, choose the file you received: CycloneDX in JSON or XML, or SPDX 2.3 in
   JSON. Leave **Product version** empty: it is read from the file (otherwise, type it). The file
   is refused if it is larger than 10 MB, lists more than 10,000 components or is an XML file that
   declares entities.
3. The product card shows its **match with the inventory**:
   - **Matched with the inventory**: a single software matches, by CPE identifier (products and
     aliases of the vulnerability watch), by purl or by name. The link opens the software, and a
     badge tells whether the version is installed and on how many computers;
   - **Ambiguous**: several software have this name (for instance in two entities); choose the
     right one in the list and click **Link to this software**;
   - **Not found in the inventory**: choose the software in the drop-down list, or leave it as is
     if you do not use this product yet.
4. The **known vulnerabilities of the components** are those cited by the file and those the
   vulnerability watch knows for these components and versions. Then import the supplier's VEX
   document in **Import a VEX document** (CycloneDX VEX, OpenVEX or CSAF VEX) and choose the
   product: the status given by the supplier (affected, not affected, fixed, under investigation)
   is shown next to each vulnerability, and the **affected** and **without VEX statement** counters
   of the card change accordingly.
5. When the supplier sends a corrected version of the same bill of materials, import it again: it
   **replaces** the previous one (same product, same version), without duplicates. A software chosen
   by hand stays chosen. The statements of a VEX document imported separately, or typed in the tab,
   are **kept**: the analysis inside the SBOM does not overwrite them. Between two VEX documents,
   the most recent one according to the date written in the document wins, even if it was imported
   first.
6. The supplier's **Security** tab shows an **SBOM missing** badge until a file has been received,
   and the A.5.21 control record counts the suppliers that sent an SBOM.
7. The **licence rules** set for your own products ({{step:0472-sbom-and-vex-of-your-products}})
   also apply to the bills of materials of suppliers: each card shows the forbidden licences and
   those to review, and a waiver can cover a component. The A.5.32 control record counts these
   products with yours.
