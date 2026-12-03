import test from 'node:test'
import assert from 'node:assert/strict'
import { clockAction } from '../src/components/attendance/clockAction.js'

test('an open attendance record enables clock-out regardless of the network state', () => {
  const today = { can_clock_out: true }
  for (const network of [{ loading: true }, { error: new Error('offline') }, { data: { network_verified: false } }]) {
    assert.deepEqual(clockAction(today, network), { label: 'clock_out', enabled: true })
  }
})

test('clock-in requires both schedule eligibility and an authorized network', () => {
  const authorized = { data: { network_verified: true } }
  assert.equal(clockAction({ can_clock_in: false }, authorized).enabled, false)
  assert.equal(clockAction({ can_clock_in: true }, { data: { network_verified: false } }).enabled, false)
  assert.equal(clockAction({ can_clock_in: true }, authorized).enabled, true)
})

test('completed attendance disables both clock actions', () => {
  assert.deepEqual(clockAction({ attendance: { clock_out_at: '2026-12-02T09:00:00Z' } }, {}), { label: 'attendance_completed', enabled: false })
})
