import { describe, expect, it } from 'vitest'
import rankActivitiesChronologically from '../rankActivitiesChronologically.js'

const mainCamp = { _meta: { self: '/periods/main' } }
const preCamp = { _meta: { self: '/periods/pre' } }

function entry(start, { period = mainCamp, left = 0, end = '2026-07-20T23:00' } = {}) {
  return { start, end, left, period: () => period }
}

function activity(id, ...scheduleEntries) {
  return {
    id,
    scheduleEntries: () => ({ items: scheduleEntries }),
    rootContentNode: () => ({ _meta: { self: id } }),
  }
}

function rankedIds(activities, period = mainCamp) {
  const ranks = rankActivitiesChronologically(activities, period)
  return [...ranks].sort(([, a], [, b]) => a - b).map(([id]) => id)
}

describe('rankActivitiesChronologically', () => {
  it('uses the earliest schedule entry of each activity', () => {
    const activities = [
      activity('b', entry('2026-07-12T08:00')),
      activity('a', entry('2026-07-14T08:00'), entry('2026-07-11T08:00')),
    ]
    expect(rankedIds(activities)).toEqual(['a', 'b'])
  })

  it('only considers schedule entries in the given period', () => {
    const activities = [
      activity(
        'both',
        entry('2026-05-01T08:00', { period: preCamp }),
        entry('2026-07-14T08:00')
      ),
      activity('main', entry('2026-07-12T08:00')),
    ]
    expect(rankedIds(activities, mainCamp)).toEqual(['main', 'both'])
    expect(rankedIds(activities, preCamp)).toEqual(['both'])
  })

  it('ranks parallel activities from left to right, then longer first, then by id', () => {
    const start = '2026-07-12T08:00'
    const activities = [
      activity('right', entry(start, { left: 0.5 })),
      activity('short', entry(start, { end: '2026-07-12T09:00' })),
      activity('long-b', entry(start, { end: '2026-07-12T10:00' })),
      activity('long-a', entry(start, { end: '2026-07-12T10:00' })),
    ]
    expect(rankedIds(activities)).toEqual(['long-a', 'long-b', 'short', 'right'])
  })
})
