### Look at the external posture of a supplier

Before entrusting data or a service to a supplier, you can see in one click what anyone can see of
it from the Internet, without asking it anything and without any intrusive test:

1. An administrator enables the feature in **Setup > Plugins > GRC Manager**, **Connectors** tab,
   **External posture of suppliers** block (it is disabled by default because it queries the DNS,
   port 443 and the public RDAP registry). The administrator also chooses how many domains the
   automatic task checks again at each run.
2. On the supplier form (**Management > Suppliers**), **Security** tab, the **External posture**
   block suggests its domain from its website. Enter a domain name only, for example `example.com`
   (no full address), then **Save** and **Check now**. The same block is in the **External
   posture** tab of each evaluation of the supplier.
3. The table shows SPF and DMARC (a supplier without an enforced DMARC policy can be spoofed by
   fake e-mails, such as fake invoices), the certificate of its website (trusted, expiry date,
   protocol), the expiry date of its domain and whether CAA is published. Each gap has a severity
   and an advice; carry the ones that matter into the questionnaire or the treatment plan of the
   supplier risk.
4. The automatic task checks the domains again every 30 days. On the form of controls A.5.19 to
   A.5.22, the evidence frame sums up how many suppliers were checked and which ones have a gap to
   fix.
