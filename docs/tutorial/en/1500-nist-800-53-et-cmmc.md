### Follow NIST SP 800-53 and CMMC (US frameworks)

US federal agencies ask for NIST SP 800-53; the US Department of Defense asks its contractors and their
subcontractors for the CMMC. Both frameworks are disabled by default.

**Never do this**: write or attach classified information or controlled unclassified information (CUI) in GLPI.
Say what is done and where the evidence is kept, without copying it.

1. In **Setup > Plugins > GRC Manager**, **Frameworks** tab, tick **NIST SP 800-53 Rev. 5** or **CMMC**, then
   save. A **US frameworks** block appears in the same tab.
2. For the **CMMC**, choose the level written in your contracts: level 1 (15 requirements) or level 2
   (110 requirements). Save: the register is ready.
3. For **NIST SP 800-53**, do this once:
   - download the file named there from the official folder of the NIST;
   - import it as a custom framework, without enabling it: it only provides the texts;
   - go back to the block, choose the imported framework and the baseline (LOW, MODERATE or HIGH).
4. Open **GRC > Regulations > Industries and products**, then the register. Choose a family on the left, give each
   row a status and click **Save the statuses of this family**.
5. Click **Assess** to write how the requirement is met and to attach a document. "Not applicable" always needs a
   justification.

At CMMC level 2 the score starts at 110 and loses 1, 3 or 5 points for each requirement that is not met; it can be
negative. A requirement not assessed yet counts as not met. Without a system security plan (CA.L2-3.12.4), the
rule gives no score. Level 1 has no score: everything must be met.

An entity follows the assessment of its parent entity. **Create the own assessment of this entity** makes a copy
that you can change separately. Changing the baseline or the level never deletes an assessment.

The score and the rates are a help: they are neither compliance nor certification, and nothing is sent to the US
administration. A person checks the evidence and concludes. The CMMC titles are summarised by GRC Manager; the
texts of SP 800-53 are those of the NIST, in English. CMMC level 3 is not covered.
