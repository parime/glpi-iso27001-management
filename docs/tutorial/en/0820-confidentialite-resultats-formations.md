### Protect the training results: respondent threshold and results by person (A.6.3)

Training results are personal data. With three participants, a pass rate of 67 % tells who
failed; and not everyone who reads the trainings needs to know the score of each person.

1. Open **Setup > Plugins > GRC Manager**, tab **People and policies**, frame **Trainings:
   confidentiality of the results**.
2. Set the **Minimum number of respondents** (5 by default) and click **Save**. Below this number,
   the pass rates and the statistics per question (step
   {{step:0790-formation-multi-reponses-statistiques}}) show the badge **Not enough respondents to
   show a rate**, on screen, in the dashboard and in the PDF and CSV exports.
3. Open **Administration > Profiles**, choose a profile, tab **GRC Manager**: the row **Read the
   results by person (trainings)** has a box in the column **Read**. Untick it for the profiles that
   only need the aggregated rates (for instance a manager or an internal auditor), then save.
4. With a profile without this right, the form of a training keeps the list of participants, their
   status and their date (attendance sheet), but no longer their score or result; a message says
   so above the table.

Every trained person still sees their own results in **My trainings** (preferences) and in **My
GRC space**. When the plugin is updated, the profiles that already read the trainings receive this
right: nothing changes until you remove it.
