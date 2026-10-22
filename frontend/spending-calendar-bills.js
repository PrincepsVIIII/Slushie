// Inputs are validated API bills and an ISO calendar date. UTC keeps day-based
// schedules consistent across daylight-saving changes.
export function billsDueOn(bills, isoDate) {
  if (bills === null) return null;
  const date = new Date(isoDate + 'T00:00:00Z');
  const lastDay = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0)).getUTCDate();

  return bills.filter(bill => {
    const start = new Date(bill.startDate + 'T00:00:00Z');
    if (date < start) return false;
    if (bill.recurrence === 'none') return isoDate === bill.startDate;
    if (bill.recurrence === 'biweekly' || bill.recurrence === 'custom') {
      const interval = bill.recurrence === 'biweekly' ? 14 : bill.customIntervalDays;
      return ((date - start) / 86400000) % interval === 0;
    }
    // Always clamp from the original day, so Jan 31 -> Feb 28 -> Mar 31.
    const sameDay = date.getUTCDate() === Math.min(start.getUTCDate(), lastDay);
    if (bill.recurrence === 'monthly') return sameDay;
    if (bill.recurrence === 'annual') return sameDay && date.getUTCMonth() === start.getUTCMonth();
    throw new Error('Unsupported bill schedule.');
  });
}
