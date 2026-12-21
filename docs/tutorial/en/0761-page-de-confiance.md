### Share a trust center page with your customers (clause 4.2, A.5.14)

Your customers often ask the same questions: are you certified, which controls do you apply, can we
read your policy? The trust center answers them on a page served by GLPI, with only what you choose
to show. It stays disabled until an administrator opens it.

1. An administrator opens **Setup > Plugins > GRC Manager**, **General** tab, **Trust center**
   block: they tick **Serve the trust center page**, enter the **public address of GLPI** (the one
   your customers reach), the **name shown on the page** (for example the name of your
   organisation) and the default validity of access links, then save.
2. Open **GRC > ISMS organisation > Trust center**. In **Add an element**, add a certificate (body,
   end of validity, file), the summary of the statement of applicability, an approved policy, a
   validated answer of the questionnaire library or a document.
3. Each element is added **not published** and **reserved under NDA**. Choose **Make public** only
   for what anyone may read, then click **Publish**.
4. Open the address shown at the top of the page in a private browsing window: you see the page as a
   visitor does. Reserved elements are only named there.
5. When a customer has signed a non-disclosure agreement, create an **access link** for them
   (recipient, reference of the agreement, validity) and copy the link at once: it is shown only
   once. With this link, they open and download the reserved elements of your entity.
6. Revoke the link when it is no longer needed. The **Consultations with an access link** table
   shows who opened the page and downloaded what; the security audit log also keeps the IP address.

A policy that is no longer approved, an answer retired from the library or an expired certificate
disappears from the page by itself: there is nothing to remove by hand.
