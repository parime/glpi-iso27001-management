### Receive risk and incident reports from suppliers

A supplier or a partner often sees before you a risk that affects you: a vulnerability in its
product, an outage, a data leak on its side. It can report it to you through a personal link,
without a GLPI account, if your suppliers can reach your GLPI.

1. An administrator of the plugin enables **Risk and incident reports from suppliers** in the
   **General** tab of the plugin settings, just after the questionnaire link. The feature is
   disabled by default: the public page then answers "page not found".
2. Open the supplier in **Management > Suppliers**, tab **Supplier reports**. Choose how long the
   link is valid (90 days by default, 365 at most) and how many sendings are allowed, then click
   **Create a link**. Copy the link shown: it is shown only once, GLPI keeps only a fingerprint of
   it.
3. Send it to the supplier. Its page asks whether it reports a risk or an incident, a title, a
   description, how serious it thinks it is and, if it wishes, a person to contact. It accepts no
   attachment and shows nothing about you, not even the name of the supplier.
4. The reports received wait in **Management > Supplier security > Supplier reports** (button
   **Triage the reports** of the tab). Each one has a **Risk** or **Incident** badge, the
   seriousness as felt by the supplier and the warning: it is a statement to check, never evidence.
5. For each report, click **Create the risk** (a supplier risk tied to this supplier, to be
   completed), **Create the incident** (a security incident from the source "Supplier or partner",
   linked to the supplier, to be qualified), **Link** to an existing risk of the same supplier (the
   risk is not changed) or **Reject** with a reason. Nothing is created or changed before this
   click.
6. A link can be revoked at any time (button **Revoke** of the tab). The security audit log keeps
   the creation, each opening, each report received, each revocation and each decision.
