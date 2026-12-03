import test from 'node:test'
import assert from 'node:assert/strict'
import { duration } from '../src/utils/dateUtils.js'

test('attendance durations omit hours when under one hour', () => {
  assert.equal(duration(190), '3h 10m')
  assert.equal(duration(59), '59m')
  assert.equal(duration(0), '0m')
  assert.equal(duration(0, { showZeroHours: true }), '0h 0m')
  assert.equal(duration(59, { showZeroHours: true }), '59m')
  assert.equal(duration('60'), '1h 0m')
})
