### Check the licences of the components of your products (control A.5.32)

An SBOM gives the licence of each component (see step {{step:0472-sbom-and-vex-of-your-products}}).
GRC compares these licences with the rules of your organisation: a licence is allowed, to review or
forbidden. You need the right to change the plugin configuration to write the rules, and the right
to change the Asset security section to attach a waiver.

1. Open Setup > Plugins > GRC Manager, **Assets** tab, **Licences of SBOM components** frame.
2. **Licences without a rule**: keep "To review" (recommended). A licence you have not classified
   yet is then never considered allowed.
3. **Add licences**: type SPDX identifiers separated by commas (for example
   `MIT, Apache-2.0, BSD-3-Clause`), choose **Allowed**, then **Add**. The list offered while typing
   is the official SPDX list; an unknown identifier is refused with a message. You can also write a
   licence with its exception (`GPL-2.0-only WITH Classpath-exception-2.0`) or a licence of your own
   organisation (`LicenseRef-...`).
4. **Apply a copyleft family**: choose for example "Network copyleft" and **Forbidden**, then
   **Apply**. One rule is created for each licence of the family (AGPL, EUPL, OSL...); you can then
   remove any of them with its cross.
5. Open an application that has an SBOM (Assets > Appliances), **SBOM and VEX** tab. The header of
   each version shows the forbidden licences (red badge) and those to review (orange badge). The
   **Licences of the components** table lists the components to handle, with the licence at stake.
   In the full list of components, the **Licence rule** column gives the status of each one.
6. To accept a component anyway, create a waiver (GRC > Risks > Waivers), then come back to
   the tab: choose the waiver, the version concerned (or all versions) and click the attach button.
   While the waiver is in progress, the component shows "Covered by a waiver" (blue badge).
7. On the form of control A.5.32 and on the secure development register page, the **Licences of
   SBOM components** box counts the forbidden, to review and allowed licences of the latest version
   of each product.

Reading rules: with `A AND B`, both licences apply and the strictest rule wins; with `A OR B`, you
may choose, the most favourable rule wins. Everything is computed inside GLPI, nothing is sent
outside.

With the Docker Inventory plugin (0.34.0 or later), the **Docker inventory evidence** field of the same
control adds the licences of the deployed images: share of services with a known SBOM, services with a
watched or unknown licence, and their list. A service without an SBOM is not counted as compliant. The
list of licences to watch is set in Docker Inventory; it is separate from the licence rules of GRC.
