import test from 'node:test'
import assert from 'node:assert/strict'
import {cancellationCutoff, isCancellationWindowClosed} from '../src/lib/cancellationTime.js'

test('24-hour cancellation eligibility changes while the dialog remains open', () => {
  const booking={work_date:'2026-12-06',start_time:'09:00:00'}
  assert.equal(isCancellationWindowClosed(booking,Date.parse('2026-12-05T08:59:59+07:00')),false)
  assert.equal(isCancellationWindowClosed(booking,Date.parse('2026-12-05T09:00:00+07:00')),false)
  assert.equal(isCancellationWindowClosed(booking,Date.parse('2026-12-05T09:00:01+07:00')),true)
})

test('cutoff preserves appointment seconds and Vietnam timezone', () => {
  const booking={work_date:'2026-12-06',start_time:'09:00:30'}
  assert.equal(cancellationCutoff(booking),Date.parse('2026-12-05T02:00:30Z'))
  assert.equal(isCancellationWindowClosed(booking,Date.parse('2026-12-05T09:00:01+07:00')),false)
})
