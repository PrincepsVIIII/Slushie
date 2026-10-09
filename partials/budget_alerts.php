<?php
/**
 * Slushie - Budget alerts (Card #226, backend).
 *
 * One pure helper, budget_alert(), that decides whether a single budget
 * category deserves an on-screen alert and, if so, returns the level, the
 * floored percent used, and the exact message to show. The frontend card
 * (a separate task) styles it; this file only produces the text and data.
 *
 * All maths is done on integer cents with integer operations only, so no
 * float rounding can ever move a value across the 50% or 90% boundary.
 */

declare(strict_types=1);

// The two thresholds, as whole percents, kept in one place each so the
// boundaries the tests pin live in exactly one spot.
//   >= 90% of the budget -> a Warning
//   >= 50% of the budget -> a Heads up
const BUDGET_ALERT_HEADS_UP_PERCENT = 50;
const BUDGET_ALERT_WARNING_PERCENT  = 90;

/** Use a percentage calculated before display rounding and already-formatted amounts. */
function budget_alert_for_percent(string $category, int $percent, string $spentMoney, string $budgetMoney): ?array
{
    if ($percent < BUDGET_ALERT_HEADS_UP_PERCENT) {
        return null;
    }
    $warning = $percent >= BUDGET_ALERT_WARNING_PERCENT;
    return [
        'level' => $warning ? 'warning' : 'heads_up',
        'percent' => $percent,
        'message' => sprintf("%s! You've used %d%% of your %s budget (%s of %s).",
            $warning ? 'Warning' : 'Heads up', $percent, $category, $spentMoney, $budgetMoney),
    ];
}

if (!function_exists('budget_alert_money')) {
    /**
     * Format integer cents as money for an alert message: always two decimal
     * places, with thousands separators on the dollars. $120.00, $1,200.00,
     * $179.99. Done on integer cents so the cents are exact.
     */
    function budget_alert_money(int $cents): string
    {
        $neg     = $cents < 0;
        $cents   = abs($cents);
        $dollars = intdiv($cents, 100);
        $rem     = $cents % 100;

        return ($neg ? '-' : '')
            . '$' . number_format($dollars)
            . '.' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('budget_alert')) {
    /**
     * Decide the alert (if any) for one budget category.
     *
     * Returns null when there is nothing to show: a non-positive budget, a
     * negative spend (a net refund), or spending under 50% of the budget.
     * Otherwise returns:
     *   ['level' => 'warning'|'heads_up', 'percent' => int, 'message' => string]
     *
     * Only ever one alert per category: a Warning (>= 90%) takes the place of
     * a Heads up, never both.
     *
     * @return array{level:string,percent:int,message:string}|null
     */
    function budget_alert(string $category, int $spentCents, int $budgetCents): ?array
    {
        // Nothing to compare against, or a net refund: no alert.
        if ($budgetCents <= 0 || $spentCents < 0) {
            return null;
        }

        // Exact integer comparisons: spent/budget >= pct/100  <=>  spent*100 >= pct*budget.
        if ($spentCents * 100 >= BUDGET_ALERT_WARNING_PERCENT * $budgetCents) {
            $level = 'warning';
            $label = 'Warning';
        } elseif ($spentCents * 100 >= BUDGET_ALERT_HEADS_UP_PERCENT * $budgetCents) {
            $level = 'heads_up';
            $label = 'Heads up';
        } else {
            return null;
        }

        // Percent used, always rounded DOWN.
        $percent = intdiv($spentCents * 100, $budgetCents);

        $message = sprintf(
            "%s! You've used %d%% of your %s budget (%s of %s).",
            $label,
            $percent,
            $category,
            budget_alert_money($spentCents),
            budget_alert_money($budgetCents)
        );

        return [
            'level'   => $level,
            'percent' => $percent,
            'message' => $message,
        ];
    }
}
