### Apply an OSCAL profile (baseline) to an imported framework

An OSCAL profile says which controls of a catalog are kept and how their parameters are set: for
example the LOW, MODERATE and HIGH baselines that NIST publishes for the SP 800-53 catalog. It applies
to a framework already imported from its catalog ({{step:0780-import-oscal}}).

1. Open **Setup > Plugins > GRC Manager**, **Frameworks** tab, **Apply an OSCAL profile** block.
2. Choose the framework and the profile file (`.json`, `.xml` or `.yaml`), then click **Analyse the
   profile**. The profile is first checked against the official NIST schema: a non-compliant profile
   is refused and nothing is saved.
   If the profile imports other profiles (a baseline tailored from a NIST baseline, for example),
   select them together in the same field: they are recognised by their file name, even when published
   in another of the three formats. No address cited by the profile is opened; the catalog is the
   chosen framework. A profile that imports itself is refused.
3. The preview shows, for each requirement, whether it is **selected** or **excluded**, the proposed
   status and the parameters set by the profile. An excluded requirement not yet assessed is proposed
   as "Not applicable", with the **Justification to write** badge. A requirement already assessed keeps
   its status, and a justification already written is never replaced. Profile controls missing from
   the framework and text changes of the profile are listed as ignored. Under the badges, **Imports of
   the profile** shows what each import refers to: a profile sent, or the catalog (the chosen
   framework).
4. Click **Apply the profile**. The operation is recorded in the audit log.

On the framework page (**Regulations**), the applied profile is shown under the title, each
requirement has its **Selected by the profile** or **Excluded by the profile** badge and the parameters
set. Write the justification of the exclusions in the **Comment** column, as in a Statement of
Applicability: the auditor finds there why each control was left out.
