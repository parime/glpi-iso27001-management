### Analyse the threats to an application with STRIDE (controls A.8.25 to A.8.27)

During the audit, you are often asked how threats are taken into account when designing an
application developed in-house. The **Threat analysis** tab of the application keeps the record.
You need the **Asset security** right and read access to appliances.

1. Open the fictitious application "HR portal" (Assets > Appliances), then the **Threat analysis**
   tab. If the application has no **Secure development** sheet yet, a box suggests filling it in:
   without it, the analysis does not count in the register.
2. Click **Add a threat**. Choose the **STRIDE category** (spoofing, tampering, repudiation,
   information disclosure, denial of service or elevation of privilege; the **STRIDE categories**
   link opens the Microsoft documentation that defines them), give the **component or data flow**
   (for example "login page"), describe the threat, the **measure chosen** and the **status**. A
   measure in place must be described.
3. If the threat needs to be followed in the risk register, choose the matching **risk of the
   register**. A risk you cannot read is not offered. If it does not exist yet, click **Create a
   risk** in the **Risk of the register** column of the threat (risk creation right): the risk is
   created with the name of the application, the category, the component, the threat and the
   measure chosen, linked to the threat, and its form opens so that you complete the assessment.
4. The summary at the top of the tab counts the threats per category: a greyed category has no
   threat studied yet. **Edit** and **Delete** act on one line.
5. When the analysis is reviewed (at least every 12 months and after each major change), write a
   comment and click **Record a review today**. The review keeps the date, the person, the number
   of threats and of open threats; the badge shows the date of the next review, or an overdue
   review.
6. On the form of controls A.8.25 to A.8.27 of the SoA, the **Threat analysis of the applications
   (STRIDE)** box counts the applications of the register that have an analysis, those reviewed in
   the last 12 months and the threats still open.
7. To hand the analysis to the auditor, click **Export the analysis as PDF** above the list of
   threats. The report shows the summary, the threats by STRIDE category with their measure, status
   and risk, and the dated reviews.
