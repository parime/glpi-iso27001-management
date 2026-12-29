# Check GRC Manager with a screen reader (NVDA)

[Version française](ACCESSIBILITY_NVDA.md)

Sheet to be followed by a person, about one hour. No result has been recorded yet: see the
[accessibility statement](ACCESSIBILITY.en.md).

## Prepare

- Windows, up-to-date NVDA (<https://www.nvaccess.org/>), Firefox or Chrome, mouse put aside.
- A test instance with an incident, a risk, a control, an evidence request in your name and a policy
  sent to you for approval.
- Useful keys: `Tab` and `Shift+Tab` (next, previous field), `H` (heading), `T` (table),
  `Ctrl+Alt+arrows` (cells), `F` (field), `B` (button), `Insert+F7` (list of links and headings),
  `Insert+Space` (focus or browse mode).

## To check on each screen

1. The page title is read, and the list of headings follows the order of the screen.
2. Each field announces its label, and whether it is required.
3. Each button announces what it does, even when it only shows an icon.
4. In a table, the column header is read when moving to another cell.
5. The result of an action (saved, refused, error) is read without moving the cursor.
6. The focus stays visible and is not lost after a tab or a dialog.

## The five journeys

| Journey | Start | Steps | Expected |
|---|---|---|---|
| 1. Report an incident | Assistance > Security incidents | Add, title, description, classification, Add | The created incident is announced; its tabs can be read and opened with the keyboard |
| 2. Rate a risk | Risks > register, open a record | Probability, impact, Save, then the Trajectory and Reviews tabs | The resulting level is read by name, not by colour only; the curves have a description |
| 3. Approve a SoA control | Controls and SoA, open a control | Applicability, justification, status, Save, then approval of the SoA | The status and the justification are read together |
| 4. Answer an evidence request | My space, evidence requests | Open the request, attach a file, comment, send | The attached file and the sending are announced |
| 5. Approve a policy | My space, policies to approve | Read the version, comment, approve; do it again with a rejection without a comment | The decision is announced; the rejection without a comment gives an error that is read |

## Record the result

For each journey: passed, passed with difficulty or blocked; versions of NVDA, the browser, GLPI and
the plugin; for each defect, the screen, what NVDA read and what you expected. To be published in issue
[#663](https://github.com/parime/glpi-iso27001-management/issues/663).

Already known, in the GLPI core: date fields without a label, text editor without a title, file upload
without a label.
