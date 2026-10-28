<?php
declare(strict_types=1);

/**
 * Slushie - "Download PDF" monthly statement button (card #248, story #116).
 *
 * Shared by Overview, Budgets and Spending Analytics so it looks and works the
 * same everywhere. Each page:
 *   - links frontend/statement_download.css after its own <style>,
 *   - calls statement_download_controls() inside its .btns header row,
 *   - loads frontend/statement_download.js.
 * Clicking "Download PDF" opens a small dialog that asks which month to
 * download (this month by default), then downloads that month's PDF from
 * api/statement.php (card #249).
 */

function statement_download_controls(): void
{
    $month = new DateTimeImmutable('first day of this month', new DateTimeZone('America/New_York'));
    $options = '';
    for ($i = 0; $i < 24; $i++) {
        $options .= sprintf('<option value="%s">%s</option>', $month->format('Y-m'), $month->format('F Y'));
        $month = $month->modify('-1 month');
    }
    ?>
<button type="button" class="btn" id="statement-open" aria-haspopup="dialog">Download PDF</button>
<dialog class="statement-dialog" id="statement-dialog" aria-labelledby="statement-title">
  <form method="dialog" id="statement-form">
    <h2 id="statement-title">Download monthly statement</h2>
    <p>Choose the month you want as a PDF.</p>
    <label for="statement-month">Month</label>
    <select id="statement-month"><?= $options ?></select>
    <div class="statement-error" id="statement-error" role="alert" hidden>Couldn't download your statement. Please try again.</div>
    <div class="statement-actions">
      <button type="button" class="btn" id="statement-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="statement-download">Download PDF</button>
    </div>
  </form>
</dialog>
    <?php
}
