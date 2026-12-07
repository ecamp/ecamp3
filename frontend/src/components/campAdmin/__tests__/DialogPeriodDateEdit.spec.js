import { describe, expect, it, vi } from 'vitest'
import { shallowMount } from '@vue/test-utils'
import flushPromises from 'flush-promises'
import dayjs from '@/helpers/dayjs.js'
import DialogPeriodDateEdit from '@/components/campAdmin/DialogPeriodDateEdit.vue'

function createPeriod(id, start, end, camp) {
  const scheduleEntries = { _meta: { self: `/schedule_entries?period=/periods/${id}` } }
  const days = { _meta: { self: `/days?period=/periods/${id}` } }
  return {
    _meta: { self: `/periods/${id}` },
    description: `Period ${id}`,
    start,
    end,
    camp: () => camp,
    scheduleEntries: () => scheduleEntries,
    days: () => days,
  }
}

function createCamp() {
  const periods = { items: [] }
  const camp = { periods: () => periods }
  periods.items.push(
    createPeriod(1, '2024-07-01', '2024-07-07', camp),
    createPeriod(2, '2024-08-01', '2024-08-07', camp)
  )
  return camp
}

async function mountDialog({
  mode = 'move',
  patch = vi.fn().mockResolvedValue({}),
} = {}) {
  const camp = createCamp()
  const [period, otherPeriod] = camp.periods().items
  const api = {
    get: () => ({
      _meta: {
        load: Promise.resolve({
          start: period.start,
          end: period.end,
          moveScheduleEntries: false,
        }),
      },
    }),
    patch,
    reload: vi.fn().mockResolvedValue({}),
  }
  const wrapper = shallowMount(DialogPeriodDateEdit, {
    props: { period, mode },
    global: {
      mocks: { $t: (key) => key, $date: dayjs, api },
      stubs: {
        DialogForm: {
          props: ['submitAction'],
          template: '<button data-testid="submit" @click="submitAction" />',
        },
        EForm: true,
        EDatePicker: true,
        ETextField: true,
      },
    },
  })
  wrapper.vm.open()
  await flushPromises()
  return { wrapper, period, otherPeriod, api }
}

async function submit(wrapper) {
  await wrapper.find('[data-testid="submit"]').trigger('click')
  await flushPromises()
}

describe('DialogPeriodDateEdit', () => {
  it.each([['move'], ['changeStart'], ['changeEnd']])(
    'reloads the schedule entries and days of all periods in the camp after saving in mode %s',
    async (mode) => {
      const { wrapper, period, otherPeriod, api } = await mountDialog({ mode })

      await submit(wrapper)

      expect(api.patch).toHaveBeenCalledOnce()
      expect(api.reload).toHaveBeenCalledWith(period.scheduleEntries())
      expect(api.reload).toHaveBeenCalledWith(period.days())
      expect(api.reload).toHaveBeenCalledWith(otherPeriod.scheduleEntries())
      expect(api.reload).toHaveBeenCalledWith(otherPeriod.days())
    }
  )

  it('closes the dialog after saving', async () => {
    const { wrapper } = await mountDialog()

    await submit(wrapper)

    expect(wrapper.vm.showDialog).toBe(false)
    expect(wrapper.emitted('success')).toHaveLength(1)
  })

  it('does not reload anything when saving fails', async () => {
    const { wrapper, api } = await mountDialog({
      patch: vi.fn().mockRejectedValue(new Error('nope')),
    })

    await submit(wrapper)

    expect(api.reload).not.toHaveBeenCalled()
    expect(wrapper.vm.showDialog).toBe(true)
  })
})
