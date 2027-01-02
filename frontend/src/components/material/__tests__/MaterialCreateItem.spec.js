import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { setupVuetify } from '/tests/setupVuetify.js'
import MaterialCreateItem from '../MaterialCreateItem.vue'
import MaterialListSelect from '../MaterialListSelect.vue'

setupVuetify()

const camp = { _meta: { self: '/camps/1' } }
const kitchen = { _meta: { self: '/material_lists/1' } }
const tools = { _meta: { self: '/material_lists/2' } }

let wrapper

afterEach(() => {
  wrapper?.unmount()
})

function mountWithList(materialList) {
  wrapper = mount(MaterialCreateItem, {
    props: { camp, materialList, columns: 6 },
    global: {
      stubs: {
        ETextField: true,
        ENumberField: true,
        MaterialListSelect: {
          name: 'MaterialListSelect',
          props: ['modelValue'],
          template: '<div />',
        },
      },
      mocks: { $t: (key) => key },
    },
  })
}

const selectedList = () => wrapper.findComponent(MaterialListSelect).props('modelValue')

describe('MaterialCreateItem', () => {
  it('preselects the displayed list after switching to another list', async () => {
    mountWithList(kitchen)
    expect(selectedList()).toBe(kitchen._meta.self)

    await wrapper.setProps({ materialList: tools })

    expect(selectedList()).toBe(tools._meta.self)
  })

  it('keeps the entered values when switching to another list', async () => {
    mountWithList(kitchen)
    await wrapper.setData({ materialItem: { article: 'Rope' } })

    await wrapper.setProps({ materialList: tools })

    expect(wrapper.vm.materialItem).toEqual({
      article: 'Rope',
      materialList: tools._meta.self,
    })
  })
})
