### Link AI threats (MITRE ATLAS) to your risks

MITRE ATLAS lists the tactics and techniques used against artificial intelligence systems (prompt
injection, training data poisoning, model theft...) and the mitigations that counter them. The
catalog is disabled by default.

1. In **Setup > Plugins > GRC Manager**, **Frameworks** tab, open the **Control catalogs** family,
   tick **MITRE ATLAS** and save.
2. Open **GRC > Risks > Catalog of typical risks** and choose the **AI threats (MITRE ATLAS)** view.
   Expand a tactic, then a technique: its description, platforms, maturity according to MITRE and
   mitigations are shown. The **Filter** field finds a technique by identifier or keyword
   (`AML.T0051`, `prompt`...). The table at the bottom gives, for each mitigation, the matching Annex
   A controls, with the reason.
3. On a risk that concerns an AI system, **MITRE ATLAS** tab, pick a technique from the list (or
   type its identifier), add a comment if needed, then click **Link**. The tab shows the mitigations
   published by MITRE and, at the bottom, the suggested Annex A controls: a click opens them in
   **Security controls (SoA)**, a tick marks those already linked to the risk.

Techniques and mitigations come unchanged from the official MITRE data (Apache 2.0 licence, version
and date at the bottom of the page). The correspondence with Annex A is indicative, proposed by the
project: review it against your context. Unticking the catalog hides it everywhere without deleting
the links.
