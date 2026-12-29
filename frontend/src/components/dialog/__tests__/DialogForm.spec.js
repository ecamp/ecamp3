import { describe, expect, it, vi } from 'vitest'
import { shallowMount } from '@vue/test-utils'
import { setupVuetify } from '/tests/setupVuetify.js'
import DialogForm from '@/components/dialog/DialogForm.vue'

setupVuetify()

describe('DialogForm', () => {
  it('clears saving state when submission fails', async () => {
    const submitAction = vi.fn().mockRejectedValue(new Error('reload failed'))
    const wrapper = shallowMount(DialogForm, {
      props: { modelValue: true, submitAction },
      global: { mocks: { $t: (key) => key } },
    })

    await expect(wrapper.vm.doSubmit()).rejects.toThrow('reload failed')

    expect(wrapper.vm.isSaving).toBe(false)
    expect(wrapper.emitted('update:savingOverride')).toEqual([[true], [false]])
  })
})
