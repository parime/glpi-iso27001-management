### Use the GLPI configuration audit as evidence

Several Annex A controls also apply to GLPI itself: passwords, two-factor authentication, privileged
accounts, logging, configuration. The Configuration GLPI Auto plugin (1.30.0 or later) audits these
settings; GRC reads its latest audit and shows it on the controls concerned.

1. In Configuration GLPI Auto, open the configuration audit page: each visit records the audit of the
   day. To avoid having to remember it, enable its periodic report.
2. In GRC, open a control, for example A.8.2. The **GLPI configuration audit (Configuration GLPI
   Auto)** box gives the date and validity of the audit, the hardening score and the checks linked to
   the control, failed ones first.
3. An audit that is too old is marked **Expired**: it no longer counts as evidence. Follow the link to
   the audit page to run it again.
4. When a critical check fails in two audits in a row, **Propose a gap** opens a pre-filled
   nonconformity. Review it, choose an owner and a due date, then click **Add**. Nothing is created
   before; the control then shows the open gap.
5. In the plugin configuration, **Connectors** tab, set the validity period (30 days by default) and
   the controls covered by each check, or turn this evidence off.

The box is only shown to profiles that can open the audit page: read access to the GLPI configuration
and to Configuration GLPI Auto. If no Blueprint has been applied, the drift is shown as not assessed.
GRC changes nothing in the other plugin.
