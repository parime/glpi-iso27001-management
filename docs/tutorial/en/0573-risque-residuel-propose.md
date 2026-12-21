### Get a suggested residual risk from the controls and the treatment plan (clauses 6.1.3 and 8.3)

Residual risk is often rated once, then forgotten while controls progress or fail their tests. The
plugin suggests a residual rating from the actual state of the controls linked to the risk and of
its treatment plan. It is only a suggestion: nothing changes without the risk owner's agreement.

1. Open a risk whose initial probability and impact are assessed, and link controls to it (control
   form, linked risks) or add actions to its treatment plan.
2. On the risk form, under the rating, the **Suggested residual risk** line shows the suggested
   level (colour badge), the matching probability and impact, and whether it **differs from** or
   **matches** the current residual rating.
3. Click **See the explanation**, or open the **Suggested residual risk** tab: the **coverage of
   the risk** (in %), the list of linked controls with their implementation status, latest
   effectiveness test, maturity and **effect**, and the progress of the treatment plan. **How is
   the suggestion calculated?** details the formula.
4. If you are the risk owner (or, for a risk without an owner, someone who can update it), click
   **Accept the suggested residual rating**. The residual probability and impact are replaced and
   the risk history keeps track of the change. When the validation of rating changes is enabled,
   the suggestion is sent for validation like any other change.
5. When a linked control fails its effectiveness test while the risk was judged acceptable
   (accepted, or within the appetite), a **red alert** is shown on the risk form, a message warns
   the person who records the test, and the dashboard card **Acceptable risks with a failing
   control** counts them. Then review the rating and the treatment decision.
6. Settings, in Setup > Plugins > GRC Manager, **Risks** tab, **Suggested residual risk** box:
   display of the suggestion and **maximum reduction of the probability** (2 levels by default),
   reached when every control is fully effective and every action is completed.
