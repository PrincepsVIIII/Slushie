  <header class="projection-header">
    <h1 id="projection-title" tabindex="-1">Future Projections</h1>
    <p id="projection-intro">See how your balances and monthly investments could grow.</p>
  </header>

  <p id="projection-announcement" class="projection-announcement" role="status" aria-atomic="true"></p>
  <p id="projection-loading" class="projection-help" hidden>Loading projection…</p>
  <div id="projection-request-error" class="projection-feedback" hidden>
    <p id="projection-error-message" role="alert"></p>
    <button class="btn" id="projection-retry" type="button" hidden>Try again</button>
    <button class="btn" id="projection-reload" type="button" hidden>Reload page</button>
  </div>

  <div id="projection-content" class="projection-content" hidden>
    <form id="projection-form" class="projection-panel" novalidate>
      <h3>Build your projection</h3>
      <div class="projection-start">
        <p>Starting Balance</p>
        <strong id="projection-starting-balance"></strong>
        <p id="projection-source" class="projection-help"></p>
      </div>
      <details class="projection-account-picker" id="projection-account-picker" hidden>
        <summary>Choose accounts <span id="projection-selection-count"></span></summary>
        <div class="projection-picker-groups">
          <fieldset class="projection-account-group" id="projection-investments" aria-describedby="projection-investment-error" hidden>
            <legend>Investments</legend>
            <div id="projection-investment-options"></div>
            <p id="projection-investment-error" class="projection-field-error" hidden></p>
          </fieldset>
          <fieldset class="projection-account-group" id="projection-banks" aria-describedby="projection-bank-error" hidden>
            <legend>Savings &amp; bank accounts</legend>
            <div id="projection-bank-options"></div>
            <p id="projection-bank-error" class="projection-field-error" hidden></p>
          </fieldset>
        </div>
      </details>
      <div class="field">
        <label for="projection-monthly">Monthly investment</label>
        <input id="projection-monthly" name="monthlyContribution" type="text" inputmode="decimal" maxlength="11"
               autocomplete="off" required data-money-zero="true" aria-describedby="projection-monthly-help projection-monthly-error">
        <p id="projection-monthly-help" class="projection-help"></p>
        <p id="projection-monthly-error" class="projection-field-error" hidden></p>
      </div>
      <div class="field">
        <label for="projection-year">Target year</label>
        <input id="projection-year" name="targetYear" type="text" inputmode="numeric" maxlength="4"
               autocomplete="off" required aria-describedby="projection-year-help projection-year-error">
        <p id="projection-year-help" class="projection-help"></p>
        <p id="projection-year-error" class="projection-field-error" hidden></p>
      </div>
      <div class="field">
        <label for="projection-strategy">Investment strategy</label>
        <select id="projection-strategy" name="strategy" aria-describedby="projection-strategy-error"></select>
        <p id="projection-strategy-error" class="projection-field-error" hidden></p>
      </div>
      <button type="submit" class="btn primary" id="projection-update">Update projection</button>
    </form>

    <section class="projection-panel projection-results" aria-labelledby="projection-estimate-heading">
      <h3 id="projection-estimate-heading"></h3>
      <p id="projection-estimate" class="projection-estimate"></p>
      <p id="projection-assumptions" class="projection-help"></p>
      <p id="projection-draft-note" class="projection-draft-note" hidden>Showing the last applied projection. Select Update projection to apply your changes.</p>
      <figure class="projection-growth">
        <figcaption>
          <h4>Investment growth</h4>
          <ul class="projection-legend" aria-label="Chart legend">
            <li><span class="projection-swatch" aria-hidden="true"></span>Projected balance</li>
            <li><span class="projection-swatch projection-swatch-principal" aria-hidden="true"></span>Starting balance + additions</li>
          </ul>
        </figcaption>
        <svg id="projection-growth-chart" role="img" aria-labelledby="projection-chart-title" aria-describedby="projection-chart-description"></svg>
      </figure>
      <dl class="projection-breakdown">
        <div><dt id="projection-start-label">Starting investments</dt><dd id="projection-breakdown-start"></dd></div>
        <div><dt>Monthly additions</dt><dd id="projection-breakdown-additions"></dd></div>
        <div><dt>Estimated growth</dt><dd id="projection-breakdown-growth"></dd></div>
      </dl>
      <details id="projection-years" class="projection-years">
        <summary>See exact chart values by year</summary>
        <table aria-label="Yearly projection values">
          <thead>
            <tr><th scope="col">Year</th><th scope="col">Projected balance</th><th scope="col">Starting balance + additions</th></tr>
          </thead>
          <tbody id="projection-year-rows"></tbody>
        </table>
      </details>
      <p class="projection-help projection-method">Illustrative estimate with monthly compounding and contributions at month-end. Taxes, fees, and inflation are excluded.</p>
    </section>
  </div>
