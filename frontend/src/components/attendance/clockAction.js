export function clockAction(today, network) {
  if (today?.can_clock_out) return { label: 'clock_out', enabled: true }
  if (today?.attendance?.clock_out_at) return { label: 'attendance_completed', enabled: false }
  return { label: 'clock_in', enabled: Boolean(today?.can_clock_in && !network.loading && !network.error && network.data?.network_verified) }
}

