// Pure helper functions: turn the list of rows from the API into numbers for the dashboard.
// No React here, so each function is easy to explain and test.

const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

// MySQL gives "2026-12-03 08:40:00". Replacing the space with "T" makes it a valid JS date.
export function toDate(value) {
  return new Date(String(value).replace(' ', 'T'))
}

function isSameDay(a, b) {
  return a.toDateString() === b.toDateString()
}

// The four KPI cards at the top.
export function kpis(rows) {
  const now = new Date()
  const weekAgo = new Date(now.getTime() - 7 * 24 * 60 * 60 * 1000)
  const dates = rows.map((r) => toDate(r.created_at))
  return {
    total: rows.length,
    today: dates.filter((d) => isSameDay(d, now)).length,
    week: dates.filter((d) => d >= weekAgo).length,
    latest: dates.length ? new Date(Math.max(...dates)) : null,
  }
}

// Count of rows per month for the last 12 months (oldest first).
export function perMonth(rows) {
  const now = new Date()
  const months = []
  for (let i = 11; i >= 0; i--) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    months.push({ key: `${d.getFullYear()}-${d.getMonth()}`, label: MONTH_NAMES[d.getMonth()], count: 0 })
  }
  rows.forEach((r) => {
    const d = toDate(r.created_at)
    const m = months.find((x) => x.key === `${d.getFullYear()}-${d.getMonth()}`)
    if (m) m.count++
  })
  return months
}

// 7 weekdays x 8 time slots (3 hours each) for the heatmap.
export function heatmap(rows) {
  const grid = DAY_NAMES.map(() => Array(8).fill(0))
  rows.forEach((r) => {
    const d = toDate(r.created_at)
    grid[d.getDay()][Math.floor(d.getHours() / 3)]++
  })
  return { days: DAY_NAMES, grid, max: Math.max(1, ...grid.flat()) }
}

// The weekday with the most rows, used by the green insight card.
export function busiestDay(rows) {
  if (!rows.length) return null
  const counts = Array(7).fill(0)
  rows.forEach((r) => counts[toDate(r.created_at).getDay()]++)
  const best = counts.indexOf(Math.max(...counts))
  return { day: DAY_NAMES[best], share: Math.round((counts[best] / rows.length) * 100) }
}

export function timeAgo(date) {
  if (!date) return 'No activity yet'
  const mins = Math.round((Date.now() - date.getTime()) / 60000)
  if (mins < 1) return 'Just now'
  if (mins < 60) return `${mins}m ago`
  if (mins < 1440) return `${Math.round(mins / 60)}h ago`
  return `${Math.round(mins / 1440)}d ago`
}
