### Simulate the annual losses (Monte Carlo method, clauses 6.1.2 and 6.1.3)

The annual loss expectancy is an average: it does not tell what a bad year would cost. The simulation
draws thousands of possible years from the financial estimate of the risks (step
{{step:0730-estimation-financiere-risques}}) or, failing that, from their real losses of the last three
years (step {{step:0700-evenements-de-perte}}).

1. Optional: in Setup > Plugins > GRC Manager, **Risks** tab, **Monte Carlo simulation of the losses**
   box, set the number of **simulated years** (10,000 by default) and the **seed of the random
   draws**. The same seed gives the same figures again for the same data.
2. Open GRC & Compliance > **Risk analyses** > **Financial losses** > **Loss simulation**. The **How does the simulation work?** box
   sums up the method in plain words.
3. Click **Run the simulation** (you need the right to modify the risk register). It takes a few
   seconds; the result is kept and the page then shows it without computing again. A banner tells
   when risks or losses have changed since: run it again.
4. The **All the simulated risks** box gives, before and after treatment, the average year, one year
   in two (P50), a bad year (P90, one in ten), a very bad one (P95) and an extreme year (P99), and the
   reduction brought by the treatment plans.
5. The **loss exceedance curve** reads: a point (X, Y) means that the loss of the year exceeds X with
   a probability of Y %. The list above it shows the curve of a single risk.
6. The **By risk** table gives where the data of each risk come from (financial estimate or loss
   history), its frequency, and its losses before and after treatment. A risk without values after
   treatment keeps its loss: fill in the **After treatment** column of its financial estimate.
