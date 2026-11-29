### Feed a KRI from a saved search and prepare the quarterly committee report (clauses 9.1 and 9.3)

A key risk indicator (KRI) can count the results of a GLPI saved search: for example the security
tickets open for more than 30 days, or the computers without an antivirus.

1. In GLPI, run the search you need (Assets > Computers, Assistance > Tickets...), then save it (star
   icon, "Save search"). Keep it private or make it public.
2. Open GRC > Risk analyses > Risk indicators (KRI), create an indicator, choose the source **GLPI
   saved search (number of results)** then the search in the **Saved search** field, and set the
   orange and red thresholds. The direction (a high or low value is bad) and the unit are up to you.
3. Only your own searches and public searches are offered, on a type of item you can read in full
   (for example "see all tickets", not only yours); plugin types and items with personal visibility
   (notes, knowledge base) are excluded.
4. The number of results is counted on the entity of the KRI and its sub-entities, with the rights of
   the person who chose the search (shown under **Measured with the rights of**). Only that person can
   **Measure now**; the daily automatic action (in command line mode, the one GLPI recommends)
   measures the indicator for everyone. A colleague sees
   this KRI (form, list, dashboard, alerts) only if they meet the same conditions: nothing is revealed
   that they could not see.
5. Open GRC > Risk analyses > **Risk committee report**. For the active entity and its sub-entities,
   the page shows the open information security risks and supplier risks by level, with their
   heatmap, the overdue treatment actions and each KRI, compared with the previous quarter (in red
   when the situation gets worse).
6. Choose the quarter then **Download the report (PDF)** for the management committee. The current
   quarter shows the figures of today; a past quarter, the situation recorded on its last day by the
   daily automatic action.
7. In the dashboard, the risk figures (open risks, by level, by category, pending review, supplier
   risks by level, KRI by status) can be clicked: they open the matching list, with your usual
   rights.
