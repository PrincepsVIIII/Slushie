export function categoryKey(category) {
  return category.trim().toLowerCase();
}

// Inputs are validated API data; amounts use the money module's integer units.
// Mark dates with purchases in a category whose end-of-day monthly total is
// above its effective limit (base plus carryover), without prorating it.
export function budgetOverages(spending, limits, month) {
  if (spending === null || limits === null || limits.size === 0) return null;
  const totals = new Map();
  const days = new Map();
  const dates = [...spending.keys()].filter(date => date.slice(0, 7) === month).sort();
  for (const date of dates) {
    const touched = new Set();
    for (const transaction of spending.get(date).transactions) {
      if (transaction.income || transaction.units <= 0n) continue;
      const key = categoryKey(transaction.category);
      if (!limits.has(key)) continue;
      totals.set(key, (totals.get(key) ?? 0n) + transaction.units);
      touched.add(key);
    }
    for (const key of touched) {
      const budget = limits.get(key);
      const spent = totals.get(key);
      if (spent > budget.limit) {
        if (!days.has(date)) days.set(date, []);
        days.get(date).push({...budget, spent});
      }
    }
  }
  return days;
}
