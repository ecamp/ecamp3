<!--
Displays a field as a picker (can be used with v-model)
-->

<template>
  <div class="e-form-container e-picker-base">
    <v-menu
      v-model="showPicker"
      :disabled="disabled || readonly"
      :close-on-content-click="false"
      transition="scale-transition"
      offset-y
      offset-overflow
      min-width="290px"
      max-width="290px"
    >
      <template #activator="{ props }">
        <e-text-field
          v-bind="$attrs"
          :id="id"
          ref="textField"
          v-model="fieldValue"
          :readonly="readonly"
          :disabled="disabled"
          :hide-details="hideDetails"
          :input-class="inputClass"
          :path="path"
          :label="label"
          :validation-label-override="validationLabelOverride"
          :error-messages="combinedErrorMessages"
          @click="(...args) => (openOnTextFieldClick ? onMenuOpen(props, ...args) : null)"
          @blur="debouncedParseValue.flush()"
          @update:model-value="debouncedParseValue"
        >
          <template #prepend>
            <slot
              name="prepend"
              :color="iconColor"
              :attrs="{
                'aria-label': $t(buttonAriaLabelI18nKey, 0, {
                  label: labelOrEntityFieldLabel,
                }),
              }"
              :on="{ click: (...args) => onMenuOpen(props, ...args) }"
            >
              <v-icon
                :color="iconColor"
                :aria-label="
                  $t(buttonAriaLabelI18nKey, 0, { label: labelOrEntityFieldLabel })
                "
                tabindex="-1"
                @click="(...args) => onMenuOpen(props, ...args)"
              >
                {{ icon }}
              </v-icon>
            </slot>
          </template>

          <!-- passing the append-inner slot through -->
          <template #append-inner>
            <slot name="append-inner" />
          </template>
        </e-text-field>
      </template>
      <div :id="menuId">
        <slot :value="pickerValue" :on-input="inputFromPicker" :close="closePicker" />
      </div>
    </v-menu>
  </div>
</template>

<script>
import { debounce } from 'lodash-es'
import { formComponentPropsMixin } from '@/mixins/formComponentPropsMixin.js'

/**
 * TODO: rename modelValue -> serializedValue, fieldValue -> stringValue, localValue -> internalValue to be more consistent with EParseField
 */
export default {
  name: 'BasePicker',
  inheritAttr: false,
  mixins: [formComponentPropsMixin],
  props: {
    modelValue: { type: [Number, String], required: true },
    icon: { type: String, required: false, default: null },
    iconColor: { type: String, required: false, default: null },
    readonly: { type: Boolean, required: false, default: false },
    disabled: { type: Boolean, required: false, default: false },
    errorMessages: { type: Array, required: false, default: () => [] },
    openOnTextFieldClick: { type: Boolean, required: false, default: false },
    closeOnPickerInput: { type: Boolean, required: false, default: false },
    buttonAriaLabelI18nKey: { type: String, required: true },

    /**
     * Format internal value for display in the UI
     */
    format: { type: Function, required: false, default: null },

    /**
     * Format internal value for the popup component. If omitted, uses format instead.
     */
    formatPicker: { type: Function, required: false, default: null },

    /**
     * Parse a user-supplied value into the internal format
     */
    parse: { type: Function, required: false, default: null },

    /**
     * Parse the value from the popup component into the internal format. If omitted, uses parse instead.
     */
    parsePicker: { type: Function, required: false, default: null },
  },
  emits: ['update:modelValue'],
  data() {
    return {
      // internal random string used for identifying the menu in the DOM
      random: Math.random().toString(36).substring(2),

      // internal value
      localValue: null,
      localValueInitialized: false,
      fieldValue: '',

      showPicker: false,
      parseError: null,
      // note that it is necessary to debounce in data to have one debounced function per instance, whereas
      // debouncing in watch or methods results in one global debounced function which has unwanted effects
      // when there are multiple picker instances rendered at the same time
      debouncedParseValue: debounce(this.parseValue, 500),
      clickOutsideHandler: null,
      escapeKeyHandler: null,
    }
  },
  computed: {
    // value formatted for picker component
    pickerValue() {
      if (this.formatPicker !== null) {
        return this.formatPicker(this.localValue)
      } else if (this.format !== null) {
        return this.format(this.localValue)
      } else {
        return this.localValue
      }
    },
    combinedErrorMessages() {
      if (this.parseError == null) {
        return this.errorMessages
      }
      return [...this.errorMessages, this.parseError.message]
    },
    menuId() {
      return 'picker-menu-' + this.random
    },
  },
  watch: {
    modelValue(val) {
      this.localValueInitialized = false
      this.setValue(val)
    },
    // value formatted for text field
    localValue(_) {
      if (this.format !== null) {
        this.fieldValue = this.format(this.localValue)
      } else {
        this.fieldValue = this.localValue
      }
    },
  },
  mounted() {
    this.escapeKeyHandler = (event) => {
      if (event.code === 'Escape') {
        this.closePicker()
      }
    }
    document.addEventListener('keydown', this.escapeKeyHandler)

    this.setValue(this.modelValue)
  },
  beforeUnmount() {
    if (this.clickOutsideHandler) {
      document.removeEventListener('click', this.clickOutsideHandler)
    }
    if (this.escapeKeyHandler) {
      document.removeEventListener('keydown', this.escapeKeyHandler)
    }
  },
  methods: {
    onMenuOpen(props, ...args) {
      if (typeof props.onClick === 'function') {
        return props.onClick(...args)
      }
      return () => {}
    },
    setValue(val) {
      if (this.localValue !== val) {
        this.localValue = val

        if (this.localValueInitialized) {
          this.$emit('update:modelValue', val)
          // after saving value, trigger validations
          // this.$refs.textField.$refs.validationProvider.validate(this.fieldValue)
        }
      }
      this.localValueInitialized = true
      this.setParseError(null)
    },
    async parseValue(val) {
      try {
        if (this.parse != null) {
          val = await this.parse(val)
        }
        this.setValue(val)
      } catch (error) {
        this.setParseError(error)
      }
    },
    setParseError(err) {
      this.parseError = err
    },
    closePicker() {
      this.showPicker = false
    },
    async inputFromPicker(val) {
      if (this.modelValue === val) {
        return
      }
      try {
        if (this.parsePicker !== null) {
          val = await this.parsePicker(val)
        } else if (this.parse !== null) {
          val = await this.parse(val)
        }
        this.setValue(val)
        if (this.closeOnPickerInput) {
          this.closePicker()
        }
      } catch (error) {
        this.setParseError(error)
      }
    },
  },
}
</script>
