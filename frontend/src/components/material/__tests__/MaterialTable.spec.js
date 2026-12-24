import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { setupVuetify } from '/tests/setupVuetify.js'
import MaterialTable from '../MaterialTable.vue'

setupVuetify()

const period = { _meta: { self: '/periods/1' } }

function collection(items) {
  return { items, _meta: { loading: false }, $loadItems: () => Promise.resolve() }
}

function activity(id, start) {
  return {
    id,
    rootContentNode: () => ({ _meta: { self: `/root/${id}` } }),
    scheduleEntries: () => ({
      items: [{ start, end: start, left: 0, period: () => period }],
    }),
  }
}

function materialItem(article, activityId = null) {
  return {
    id: article,
    _meta: { self: `/material_items/${article}` },
    article,
    materialList: null,
    materialNode: activityId
      ? () => ({
          root: () => ({ _meta: { self: `/root/${activityId}` } }),
          $href: () => Promise.resolve(`/root/${activityId}`),
        })
      : null,
  }
}

const items = [
  materialItem('Apfel', 'late'),
  materialItem('Blachen'),
  materialItem('Mehl', 'early'),
  materialItem('Seil', 'late'),
  materialItem('Zucker', 'early'),
]
const alphabetic = ['Apfel', 'Blachen', 'Mehl', 'Seil', 'Zucker']
const chronological = ['Mehl', 'Zucker', 'Apfel', 'Seil', 'Blachen']

let activitiesLoaded

function mountTable(props) {
  const activities = collection([
    activity('late', '2026-07-14T08:00'),
    activity('early', '2026-07-12T08:00'),
  ])
  activities.$loadItems = () => activitiesLoaded
  const root = {
    contentTypes: () => collection([{ name: 'Material', _meta: { self: '/ct' } }]),
    contentNodes: () => collection([]),
  }
  return mount(MaterialTable, {
    props: {
      camp: {
        _meta: { self: '/camps/1' },
        materialLists: () => collection([]),
        activities: () => activities,
      },
      materialItemCollection: collection(items),
      disabled: true,
      ...props,
    },
    global: {
      provide: { isContributor: false },
      mocks: { $t: (key) => key, api: { get: () => root } },
      directives: { resizeobserver: {} },
      stubs: { ScheduleEntryLinks: true },
    },
  })
}

const articles = (wrapper) => wrapper.findAll('tbody strong').map((el) => el.text())
const referenceHeader = (wrapper) => wrapper.findAll('th').at(-1)

describe('MaterialTable', () => {
  beforeEach(() => {
    activitiesLoaded = Promise.resolve()
  })

  it('keeps the order of the collection by default', async () => {
    const wrapper = mountTable({ period })
    await flushPromises()
    expect(articles(wrapper)).toEqual(alphabetic)
  })

  it('toggles chronological sorting with period material last', async () => {
    const wrapper = mountTable({ period })
    await flushPromises()

    await referenceHeader(wrapper).trigger('click')
    expect(articles(wrapper)).toEqual(chronological)
    expect(referenceHeader(wrapper).attributes('aria-sort')).toBe('ascending')

    await referenceHeader(wrapper).trigger('click')
    expect(articles(wrapper)).toEqual(alphabetic)
  })

  it('sorts chronologically as soon as the activities are loaded', async () => {
    const { promise, resolve } = Promise.withResolvers()
    activitiesLoaded = promise
    const wrapper = mountTable({ period })
    await referenceHeader(wrapper).trigger('click')
    await flushPromises()
    expect(articles(wrapper)).toEqual(alphabetic)

    resolve()
    await flushPromises()
    expect(articles(wrapper)).toEqual(chronological)
  })

  it('still sorts other columns in both directions', async () => {
    const wrapper = mountTable({ period })
    await flushPromises()
    const articleHeader = wrapper
      .findAll('th')
      .find((th) => th.text().includes('fields.article'))

    await articleHeader.trigger('click')
    await articleHeader.trigger('click')
    expect(articles(wrapper)).toEqual(alphabetic.toReversed())
  })

  it('filters period material without changing the sorting', async () => {
    const wrapper = mountTable({ period })
    await flushPromises()
    const filterButton = referenceHeader(wrapper).find('button')

    await filterButton.trigger('keydown', { key: 'Enter' })
    await filterButton.trigger('click')

    expect(articles(wrapper)).toEqual(['Blachen'])
    expect(referenceHeader(wrapper).attributes('aria-sort')).toBeUndefined()
  })

  it('offers no chronological sorting without a period', async () => {
    const wrapper = mountTable({ hidePeriodFilter: true })
    await flushPromises()

    await referenceHeader(wrapper).trigger('click')

    expect(articles(wrapper)).toEqual(alphabetic)
    expect(referenceHeader(wrapper).text()).toBe('')
  })
})
