import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { reactive } from 'vue'
import { setupVuetify } from '/tests/setupVuetify.js'
import MaterialTable from '../MaterialTable.vue'

setupVuetify()

const kitchen = { _meta: { self: '/material_lists/1' }, name: 'Kitchen' }
const tools = { _meta: { self: '/material_lists/2' }, name: 'Tools' }
const camp = {
  materialLists: () => ({ _meta: { loading: false }, items: [kitchen, tools] }),
}

let wrapper
let clientWidth
let collection
let api

function createItem(id, article) {
  return {
    _meta: { self: `/material_items/${id}` },
    id,
    article,
    quantity: 1,
    unit: null,
    done: false,
    materialNode: null,
    materialList: () => kitchen,
  }
}

async function mountTable(width, props) {
  clientWidth.mockReturnValue(width)
  wrapper = mount(MaterialTable, {
    props: { camp, materialItemCollection: collection, ...props },
    global: {
      provide: { isContributor: true },
      mocks: { $t: (key) => key, api },
      directives: { resizeobserver: {} },
      stubs: {
        ApiCheckbox: true,
        ApiNumberField: true,
        ApiTextField: true,
        ApiSelect: { name: 'ApiSelect', emits: ['saved'], template: '<div />' },
        DialogMaterialItemCreate: true,
        DialogMaterialItemEdit: {
          name: 'DialogMaterialItemEdit',
          emits: ['success'],
          template: '<div />',
        },
        MaterialCreateItem: true,
        PromptEntityDelete: true,
      },
    },
  })
  await flushPromises()
}

const displayedArticles = () => wrapper.vm.materialItemsData.map((item) => item.article)

beforeEach(() => {
  clientWidth = vi.spyOn(Element.prototype, 'clientWidth', 'get')
  collection = reactive({
    _meta: { self: '/material_items?materialList=1', loading: false },
    items: [createItem('1', 'Pan'), createItem('2', 'Hammer')],
  })
  api = {
    reload: vi.fn(async (target) => {
      target.items = target.items.filter((item) => item.article !== 'Hammer')
    }),
  }
})

afterEach(() => {
  wrapper?.unmount()
  vi.restoreAllMocks()
})

describe('MaterialTable', () => {
  it.each([
    ['select', 1000, 'ApiSelect', 'saved'],
    ['edit dialog', 400, 'DialogMaterialItemEdit', 'success'],
  ])(
    'removes an item moved to another list using the %s',
    async (_, width, component, event) => {
      await mountTable(width, { materialList: kitchen })
      expect(displayedArticles()).toEqual(['Pan', 'Hammer'])

      wrapper.findAllComponents({ name: component })[1].vm.$emit(event)
      await flushPromises()

      expect(api.reload).toHaveBeenCalledExactlyOnceWith(collection)
      expect(displayedArticles()).toEqual(['Pan'])
    }
  )

  it('does not reload when the items are not filtered by list', async () => {
    await mountTable(1000, { materialList: null })

    wrapper.findAllComponents({ name: 'ApiSelect' })[1].vm.$emit('saved')
    await flushPromises()

    expect(api.reload).not.toHaveBeenCalled()
  })
})
