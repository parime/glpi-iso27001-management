### Describe the business data your processes use

A business process needs applications and servers, but above all **data**: the customer file,
payroll, manufacturing drawings. GRC Manager describes them separately, so that you find them in
the BIA, in the IT system map and in the risk analysis without mixing them up with a server.

1. Open **Assistance > Crisis and continuity**, **Business impact analysis** tab, then
   **Business data** and **Add**. Give a name (for example "Customer file"), an owner, the confidentiality, integrity and availability, and the
   **RPO**: the maximum acceptable data loss. State whether the data contains personal data.
2. **Business processes** tab of the data: choose each process that uses it and its usage
   (**Creates it**, **Updates it** or **Reads it**). You can do the same from the process,
   **Business data** tab. A process that creates or updates the data sets its RPO: a gap is shown
   if the RPO of the data is looser.
3. **Storage and processing** tab: add the application, database, server or supplier that stores
   it (**Stores it**) or processes it (**Processes it**). An item that stores the data without
   being able to restore it recently enough (its RPO, on its **C/I/A classification** tab) is
   flagged in orange.
4. **IT system map** tab of the data, or **IT system map** page: the data has its own **Business
   data** layer, between the applications and the processes. Start from a data to see the
   processes that use it, or from what stores it.
5. In the **risk register**, open a risk (for example "Theft of the customer file") and choose the
   data in **Linked business data**. The risk appears in the **Risks** tab of the data.
