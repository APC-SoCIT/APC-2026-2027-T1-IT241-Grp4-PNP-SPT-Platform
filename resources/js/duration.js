// Exam time limits are stored in minutes but shown to admins in hours,
// e.g. 90 -> "1 hr 30 min", 120 -> "2 hrs", 30 -> "30 min".
export const formatHours = (minutes) => {
    const total = Math.max(0, Math.round(Number(minutes) || 0));
    const h = Math.floor(total / 60);
    const m = total % 60;
    const hours = h === 0 ? '' : `${h} ${h === 1 ? 'hr' : 'hrs'}`;
    const mins = m === 0 ? '' : `${m} min`;
    return [hours, mins].filter(Boolean).join(' ') || '0 min';
};
