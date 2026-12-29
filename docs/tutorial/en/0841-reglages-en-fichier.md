### Copying the GRC settings from one instance to another with a YAML file (clause 7.5.3)

The plugin settings can be saved in a readable file: you keep their versions (in a Git repository
for example), have them reviewed before a change, or copy them from a test instance to production.

1. Open **Setup > Plugins > GRC Manager**, **General** tab, **Settings file (YAML)** box. It only
   appears with the right to update the plugin configuration.
2. Click **Export the settings**: the file `grcmanager-settings-<date>.yaml` holds the risk matrix and
   its labels, delays and thresholds, enabled modules and frameworks and the connector settings,
   sorted by name. Passwords, tokens and keys are never in it: they are replaced by the marker
   `<secret not exported>`.
3. On the other instance, same box, choose the file then click **Show the differences**. Nothing is
   changed yet: the **Import a settings file** page lists each proposed change with the current value
   and the value in the file.
4. Untick the lines you do not want, then click **Apply the ticked lines**. Each changed setting is
   recorded in the **audit log** (value before, value after).

Refused lines are listed with their reason and never applied: key unknown on this instance (the
import creates no setting and never writes the GLPI configuration; open and save the box of the
module first), invalid value, secret typed in the file, missing group or entity, or another matrix
size (change it first with **Change the matrix size**, **Risks** tab). The marker of a secret keeps
the value in place: enter the production secrets in their boxes. The address, the region or the
certificate verification of a connector whose secret is already saved cannot be changed by the file:
do it in the box of the connector, entering the secret again. Identifiers of groups, entities or
processes refer to the objects of the source instance: check them in the preview.

Applying a file also requires the rights to update the general configuration of GLPI and the
sensitive registers, like the boxes of the settings concerned.
