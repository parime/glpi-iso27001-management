### Justify your PCI DSS frequencies with a targeted risk analysis

PCI DSS v4.0.1 lets you choose how often some controls run (log reviews, terminal inspections, changes of
application passwords...), provided a written risk analysis justifies it (requirement 12.3.1). An analysis
is also expected for each requirement met with the customized approach (requirement 12.3.2).

1. In the plugin configuration, **Frameworks** tab, tick **PCI DSS**, then save. As long as this framework
   is not ticked, the page of the analyses does not exist.
2. Open **Regulations > Targeted risk analyses (PCI DSS)**, under **Industries and products**. The first
   table lists the nine requirements concerned, with the state of their analysis and the coverage rate.
3. On the row of a requirement, click **Write the analysis**. Fill in the assets protected, the threats,
   what makes the threat more or less likely and the impact higher or lower, then the frequency chosen and
   its justification. You can link a risk of your register.
4. If the requirement does not concern you (you have no payment terminal, for example), click **No analysis
   needed** and write why.
5. For a requirement met with a control of your own, click **Add a requirement** in the second table.
   Describe the control and its tests, designate an approver from senior management, and attach the controls
   matrix and the test results in the **Documents** tab.
6. The approver finds the analysis in **My GRC space** and clicks **Approve the analysis** at the bottom of
   the page. If the analysis changes later, it becomes "Changed since its approval" and the approval is
   asked again.
7. The next review is set twelve months after the analysis at the latest. The owner is reminded in **My GRC
   space**; after the review, they update the date of the analysis. To also get a ticket every year, enable
   **Review of the PCI DSS targeted risk analyses** in the periodic reviews.
8. Click **PDF for the assessor** to hand over all the analyses you can see, or a single one from its page.

The consistency checks report the requirements without an up-to-date analysis. The descriptions are written
by this project: only the standard published by the PCI SSC is authoritative.
