### Have the rating changes of the risks validated (requirements 6.1.2 and 8.2)

A rating changed without control distorts the register and the appetite. The optional validation of
the rating sends every change to the probability or the impact of an existing risk (initial or
residual) to one or more validators before it is applied, and keeps the full history.

1. In Setup > Plugins > GRC Manager, **Risks** tab, **Validation of rating changes** box, tick
   **Enable the validation of rating changes**, choose the **Number of steps** (1 to 5), then the
   **Validating group** of each step (for example the risk committee, then management). Save. The
   members of these groups need to be able to read the risk register.
2. Open a risk and change its probability or its impact. The **Reason for the rating change** field,
   under the rating, explains the change to the validators. Save: the other fields are saved at
   once, the rating stays the one in force and a message says the change awaits validation. The
   same goes for a mass update, the CSV import of the register or the GLPI API; the rating of a new
   risk is not concerned.
3. The members of the group of the first step find it in **GRC > My space** ("Risk rating change to
   validate") and receive a notification. The **Rating validation** tab of the risk shows the rating
   before and after, the resulting risk levels and the progress of the steps.
4. The validator clicks **Approve this step**, or **Reject the change** with a reason (required).
   The person who made the request can never validate it, nor can the same person validate two
   steps. A rejection closes the request without changing anything; the approval of the last step
   applies the rating (level recalculated, appetite checked, GLPI history kept).
5. While a request is pending, no other rating change of the risk is accepted; its author, or a
   person who can modify the risk, can **withdraw** it.
6. The history in the tab keeps, for each request, who made it and when, the rating before and
   after, the reason and the decision of each step (who, when, comment). The audit log of the plugin
   also records the requests and the decisions. Disabling the validation cancels the requests still
   pending.
