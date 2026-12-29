### Rate a technical risk with CVSS, OWASP or DREAD (clauses 6.1.2 and 8.2)

For a technical or application risk, a known method helps you justify the probability and the
impact. The plugin does the calculation, explains it and translates it into the levels of your
matrix. It is only a proposal: the rating of the risk changes only if you apply it.

1. An administrator enables the methods in Setup > Plugins > GRC Manager, **Risks** tab, **Rating
   methods** box. None is enabled by default.
2. Open a risk: under the rating, the **Rating method** line shows the latest calculation. Click
   **Rate this risk with a method (CVSS, OWASP, DREAD)**.
3. Choose the method:
   - **CVSS 3.1 or 4.0**: paste the vector of the vulnerability notice, or enter the number of a CVE
     already known to the plugin and click **Use its vector**;
   - **OWASP Risk Rating**: answer the eight likelihood questions, then the business impact or, if it
     is not known, the technical impact;
   - **DREAD**: rate the five factors from 1 to 3.
4. Add a justification and click **Calculate**. The calculation is recorded, the risk does not change.
5. Read the **Proposal**: result of the method, proposed level and explanation of each axis. Keep the
   proposed levels, or change them and give the reason, then click **Apply to the risk**. If the
   validation of rating changes is enabled, the change is sent for validation.
6. **Previous calculations** keeps each calculation, its input, the proposal and the decision.

**A CVSS score is not a risk.** It measures the severity of a vulnerability and knows nothing about
your business or your exposure. It is therefore used for the impact only. The probability is proposed
only when the vector gives the exploit maturity (metric E); otherwise, judge it yourself. **DREAD** is
simple but subjective: use it to compare threats with each other.

**How does the result become a level?** Each level starts at a value, adjustable in **Correspondence
with the levels of the matrix**. By default:

| Method | Probability | Impact |
| --- | --- | --- |
| CVSS | Exploit maturity: first level, middle level, last level | Official CVSS severity limits, on the score without the threat |
| OWASP | Average of the eight factors (0 to 9), equal parts of the scale | Average of the business impact, otherwise technical, equal parts of the scale |
| DREAD | Average of exploitability and discoverability (1 to 3), equal parts of the scale | Average of damage, reproducibility and affected users, equal parts of the scale |

The settings are kept for each matrix size. Changing them does not modify any risk.
