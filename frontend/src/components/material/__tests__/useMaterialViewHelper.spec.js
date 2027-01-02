import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { toRef } from 'vue'
import {
  toWorkbook,
  useMaterialViewHelper,
} from '@/components/material/useMaterialViewHelper.js'

const api = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@/plugins/store/index.js', () => ({ apiStore: api }))

describe('toWorkBook', () => {
  it('replaces invalid characters', () => {
    const sheets = createSheets('s?h*e[]e/t:1:')

    const workbook = toWorkbook(sheets)

    expect(workbook.SheetNames).toEqual(['sheet1'])
  })

  it('shortens sheets names with more than 31 characters', () => {
    const sheetName = 'a'.repeat(32)
    const sheets = createSheets(sheetName)

    const workbook = toWorkbook(sheets)

    expect(workbook.SheetNames).toEqual([sheetName.slice(0, 31)])
  })

  it('does not overwrite sheets when shortening them makes them not unique anymore', () => {
    const sheets = [
      ...createSheets('a'.repeat(32)),
      ...createSheets('a'.repeat(33)),
      ...createSheets('a'.repeat(34)),
    ]
    const workbook = toWorkbook(sheets)

    expect(Object.entries(workbook.Sheets)).toHaveLength(sheets.length)
    expect(workbook.SheetNames.filter((name) => name.length > 31)).toEqual([])
  })

  it('does not overwrite sheets when they have the same name', () => {
    const sheets = [...createSheets('sheet1'), ...createSheets('sheet1')]
    const workbook = toWorkbook(sheets)

    expect(Object.entries(workbook.Sheets)).toHaveLength(sheets.length)
  })
})

describe('useMaterialViewHelper', () => {
  it('reloads the material items when switching to another list', async () => {
    const reloadedLists = []
    const loaded = { $loadItems: () => Promise.resolve() }
    api.get.mockReturnValue({
      contentNodes: () => loaded,
      materialItems: ({ materialList }) => ({
        $reload: async () => reloadedLists.push(materialList),
      }),
    })
    const periods = { items: [{ _meta: { self: '/periods/1' }, end: '2027-01-01' }] }
    periods._meta = { load: Promise.resolve(periods) }
    const camp = {
      _meta: { self: '/camps/1' },
      periods: () => periods,
      categories: () => loaded,
    }
    const wrapper = mount(
      {
        props: ['materialList'],
        setup: (props) => useMaterialViewHelper(camp, toRef(props, 'materialList')),
        template: '<div />',
      },
      { props: { materialList: { _meta: { self: '/material_lists/1' } } } }
    )
    await flushPromises()
    expect(reloadedLists).toEqual(['/material_lists/1'])

    await wrapper.setProps({ materialList: { _meta: { self: '/material_lists/2' } } })

    expect(reloadedLists).toEqual(['/material_lists/1', '/material_lists/2'])
    wrapper.unmount()
  })
})

const data = [['row1']]

function createSheets(sheetName) {
  return [
    {
      sheetName: sheetName,
      data,
    },
  ]
}
