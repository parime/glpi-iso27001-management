### Keep the resilience testing programme (DORA)

The **GRC > Resilience tests (DORA)** section appears when the DORA framework is enabled
(**Setup > Plugins > GRC Manager**, **Frameworks** tab).

1. In **GRC > Business processes**, DORA tab of each process, mark the critical or important functions:
   they must be tested at least once a year.
2. Open **Resilience tests (DORA)**. The table shows the functions without a test this year; **Plan a
   test** opens a form already linked to the function.
3. Choose the type of test, the planned date, the systems tested and the testers. Tick **Independence
   checked** when the testers do not run what they test.
4. Once the test is done, record its date and result, and attach the report in the **Documents** tab:
   only the people who can open the test will be able to read it.
5. In the **Findings and remediation** tab, add each weakness with its severity and due date. Each one
   becomes a nonconformity, with its corrective action.
6. The next year, **Copy the programme** copies the tests, without their results.

**Threat-led penetration tests (TLPT).** They only concern the entities designated by their authority. If
this is your case:

1. Tick **Our entity has been designated** in the **Frameworks** tab of the setup page, and adjust the
   frequency (36 months) and the reminder if needed.
2. Give the "Threat-led penetration tests (DORA), confidential" right to the control team only, in the
   **GRC Manager** tab of a profile. Nobody has it by default, not even Super-Admin: the teams that defend
   the systems must not know that the test is taking place.
3. Create the TLPT under a code name and record each step: the due dates of the regulation are computed and
   delays are shown. Findings are recorded from the closure phase.
4. Record the date of the attestation and attach it in **Documents**. The due date of the next test is counted
   from the end of the active test; an email warns the control team lead before that date.

Official texts: [Regulation (EU) 2022/2554](https://eur-lex.europa.eu/eli/reg/2022/2554/oj), articles 24 to 27,
and [Delegated Regulation (EU) 2025/1190](https://eur-lex.europa.eu/eli/reg_del/2025/1190/oj).
