import { orderBy } from 'lodash-es'

const CHRONOLOGICAL_FIELDS = ['start', 'left', 'end']
const CHRONOLOGICAL_DIRECTIONS = ['asc', 'asc', 'desc']

function firstScheduleEntryInPeriod(activity, period) {
  const scheduleEntries = activity
    .scheduleEntries()
    .items.filter((entry) => entry.period()._meta.self === period._meta.self)
  return orderBy(scheduleEntries, CHRONOLOGICAL_FIELDS, CHRONOLOGICAL_DIRECTIONS)[0]
}

/**
 * @returns {Map<string, number>} position of each activity in the period, by URI of its root content node
 */
export default function rankActivitiesChronologically(activities, period) {
  const entries = activities.flatMap((activity) => {
    const scheduleEntry = firstScheduleEntryInPeriod(activity, period)
    if (!scheduleEntry) return []
    const { start, left, end } = scheduleEntry
    return [{ activity, start, left, end }]
  })
  const sorted = orderBy(
    entries,
    [...CHRONOLOGICAL_FIELDS, 'activity.id'],
    [...CHRONOLOGICAL_DIRECTIONS, 'asc']
  )
  return new Map(
    sorted.map(({ activity }, rank) => [activity.rootContentNode()._meta.self, rank])
  )
}
