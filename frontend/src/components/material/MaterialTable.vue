<template>
  <v-data-table
    v-resizeobserver.debounce="onResize"
    :headers="tableHeaders"
    :items="materialItemsData"
    :items-per-page="-1"
    :disable-filtering="layoutMode"
    :disable-sort="layoutMode"
    :sort-by="sortBy"
    mobile-breakpoint="0"
    item-class="rowClass"
    class="bg-transparent"
    :class="{
      'ec-material-table--dense': !isDefaultVariant,
      'ec-material-table--default': isDefaultVariant,
    }"
    hide-default-footer
    @update:sort-by="updateSortBy"
  >
    <!-- skeleton loader (slot #body overrides all others) -->
    <template
      v-if="materialItemCollection._meta.loading || camp.materialLists()._meta.loading"
      #body
    >
      <tr v-for="row in 3" :key="row">
        <td v-for="col in tableHeaders.length" :key="col">
          <v-skeleton-loader height="25" class="pr-5 mt-1" type="text" />
        </td>
      </tr>
    </template>

    <template #[`item.done`]="{ item }">
      <api-checkbox
        v-if="layoutMode || isContributor"
        :disabled="disabled || !item.materialList"
        class="ec-material-table__done"
        density="compact"
        hide-details
        :label="null"
        :uri="item.uri"
        path="done"
      />
      <v-checkbox-btn
        v-else
        class="ec-material-table__done"
        density="compact"
        hide-details
        :ripple="false"
        :label="null"
        :model-value="item.done"
        :disabled="layoutMode || disabled"
        readonly
      />
    </template>

    <template #[`item.quantity`]="{ item }">
      <api-number-field
        v-if="!item.readonly"
        :disabled="layoutMode || disabled"
        density="compact"
        :uri="item.uri"
        vee-rules="greaterThan:0"
        path="quantity"
        :validation-label-override="$t('entity.materialItem.fields.quantity')"
        inputmode="decimal"
      />
      <span v-if="item.readonly">{{ item.quantity }}</span>
    </template>

    <template #[`item.unit`]="{ item }">
      <api-text-field
        v-if="!item.readonly"
        :disabled="layoutMode || disabled"
        density="compact"
        :uri="item.uri"
        path="unit"
        maxlength="32"
      />
      <span v-if="item.readonly">{{ item.unit }}</span>
    </template>

    <template #[`item.article`]="{ item }">
      <template v-if="isDefaultVariant">
        <api-text-field
          v-if="!item.readonly"
          :disabled="layoutMode || disabled"
          density="compact"
          :uri="item.uri"
          path="article"
          maxlength="64"
        />
        <strong v-if="item.readonly">{{ item.article }}</strong>
      </template>
      <template v-else>
        <div class="d-flex">
          <span v-if="item.combinedQuantity">{{ item.combinedQuantity }}&nbsp;</span
          ><strong>{{ item.article }}</strong>
        </div>
        <small v-if="!materialList" class="opacity-60">{{ item.listName }}</small>
      </template>
    </template>

    <template #[`item.listName`]="{ item }">
      <api-select
        v-if="!item.readonly"
        :disabled="layoutMode || disabled"
        density="compact"
        :uri="item.uri"
        path="materialList"
        :items="materialLists"
      />
      <span v-if="item.readonly">{{ item.listName }}</span>
    </template>

    <template #[`item.lastColumn`]="{ item }">
      <!-- Activity link (only visible in full period view) -->
      <ScheduleEntryLinks
        v-if="period && item.entityObject && item.entityObject.materialNode"
        :activity-promise="findOneActivityByContentNode(item.entityObject)"
      />

      <!-- Action buttons -->
      <template v-if="!item.readonly && !layoutMode && !disabled">
        <PromptEntityDelete
          v-if="isDefaultVariant"
          :entity="item.uri"
          :success-handler="() => reloadMaterialList(item)"
          :warning-text-entity="item.article"
          :btn-attrs="{
            class: 'v-btn--has-bg',
            disabled: layoutMode || disabled,
            bg: true,
            variant: 'text',
            width: !isDefaultVariant ? '100%' : null,
            iconOnly: true,
            btnIcon: false,
          }"
        />
        <DialogMaterialItemEdit
          v-else
          :material-item-uri="item.uri"
          :delete-success-handler="() => reloadMaterialList(item)"
        >
          <template #activator="{ props }">
            <ButtonEdit v-bind="props" variant="tonal" small text />
          </template>
        </DialogMaterialItemEdit>
      </template>

      <!-- loading spinner for newly added items -->
      <div v-if="item.new">
        <v-progress-circular
          v-if="!item.serverError"
          size="16"
          indeterminate
          color="primary"
        />

        <div v-if="item.serverError" class="d-flex gap-2 align-center">
          <v-tooltip location="top" color="red-darken-2">
            <template #activator="{ props }">
              <span v-bind="props" class="text-red-darken-2">{{
                $t('global.serverError.short')
              }}</span>
            </template>
            <ServerErrorContent :server-error="item.serverError" />
          </v-tooltip>

          <ButtonRetry @click="retry(item)" />
          <ButtonCancel class="v-btn--has-bg" @click="cancel(item)">
            {{ $t('global.button.discard') }}
          </ButtonCancel>
        </div>
      </div>
    </template>

    <template #[`header.lastColumn`]="{ column, getSortIcon }">
      <div v-if="!hidePeriodFilter" class="v-data-table-header__content">
        <span>
          {{
            periodOnly
              ? $t('components.material.materialTable.periodOnly')
              : $t('components.material.materialTable.reference')
          }}
        </span>
        <v-icon
          v-if="column.sortable && !layoutMode"
          class="v-data-table-header__sort-icon"
          :icon="getSortIcon(column)"
        />
        <button
          v-if="periodFilterEnabled"
          type="button"
          class="ec-material-table__filterbutton"
          :aria-label="$t('components.material.materialTable.periodOnly')"
          :aria-pressed="periodOnly"
          :disabled="layoutMode"
          @click.stop="periodOnly = !periodOnly"
          @keydown.enter.stop
        >
          <v-icon aria-hidden="true" size="small" :color="periodOnly ? 'primary' : null">
            {{ periodOnly ? 'mdi-filter' : 'mdi-filter-outline' }}
          </v-icon>
        </button>
      </div>
    </template>

    <template #[`body.append`]>
      <!-- add new item (desktop view) -->
      <MaterialCreateItem
        v-if="!layoutMode && isDefaultVariant && !disabled && isContributor"
        key="addItemRow"
        :camp="camp"
        :columns="tableHeaders.length"
        :material-list="materialList"
        @item-adding="add"
      />
    </template>

    <template #bottom>
      <!-- add new item (mobile view) -->
      <DialogMaterialItemCreate
        v-if="!layoutMode && !isDefaultVariant && !disabled && isContributor"
        :camp="camp"
        :material-item-collection="materialItemCollection"
        :material-list="materialList"
        @item-adding="add"
      >
        <template #activator="{ props }">
          <ButtonAdd class="mt-5" v-bind="props">
            {{ $t('components.material.materialTable.addNewItem') }}
          </ButtonAdd>
        </template>
      </DialogMaterialItemCreate>
    </template>

    <template #no-data>{{ $t('components.material.materialTable.noItems') }}</template>
  </v-data-table>
</template>

<script>
import ApiTextField from '@/components/form/api/ApiTextField.vue'
import ApiSelect from '@/components/form/api/ApiSelect.vue'
import ApiCheckbox from '@/components/form/api/ApiCheckbox.vue'
import ButtonEdit from '@/components/buttons/ButtonEdit.vue'
import ButtonAdd from '@/components/buttons/ButtonAdd.vue'
import DialogMaterialItemCreate from './DialogMaterialItemCreate.vue'
import DialogMaterialItemEdit from './DialogMaterialItemEdit.vue'
import MaterialCreateItem from './MaterialCreateItem.vue'
import ScheduleEntryLinks from './ScheduleEntryLinks.vue'
import ServerErrorContent from '@/components/form/ServerErrorContent.vue'
import ButtonRetry from '@/components/buttons/ButtonRetry.vue'
import ButtonCancel from '@/components/buttons/ButtonCancel.vue'
import { errorToMultiLineToast } from '@/components/toast/toasts'
import * as Sentry from '@sentry/browser'
import { serverErrorToString } from '@/helpers/serverError.js'
import PromptEntityDelete from '@/components/prompt/PromptEntityDelete.vue'
import ApiNumberField from '@/components/form/api/ApiNumberField.vue'
import { useToast } from '@/components/toast/useToast.js'
import rankActivitiesChronologically from './rankActivitiesChronologically.js'

// Non-breaking space
const nbsp = '\u00A0'

export default {
  name: 'MaterialTable',
  components: {
    PromptEntityDelete,
    ApiCheckbox,
    ApiTextField,
    ApiNumberField,
    ApiSelect,
    DialogMaterialItemCreate,
    DialogMaterialItemEdit,
    MaterialCreateItem,
    ButtonEdit,
    ButtonAdd,
    ButtonRetry,
    ButtonCancel,
    ScheduleEntryLinks,
    ServerErrorContent,
  },
  inject: ['isContributor'],
  props: {
    // camp Entity
    camp: { type: Object, required: true },

    disabled: { type: Boolean, default: false },

    // layoutMode=true --> data editing is disabled
    layoutMode: { type: Boolean, required: false, default: false },

    // materialItems Collection to display
    materialItemCollection: { type: Object, required: true },

    // materialNode Entity for displaying material item within an activity (should be null if period is provided)
    materialNode: { type: Object, required: false, default: null },

    // materialList if its only one
    materialList: { type: Object, required: false, default: null },

    // period Entity for displaying material items within a period (should be null if materialNode is provided)
    period: { type: Object, required: false, default: null },

    // Hide the filter button activity / period
    hidePeriodFilter: { type: Boolean, required: false, default: false },
  },
  setup() {
    const toast = useToast()
    return { toast }
  },
  data() {
    return {
      newMaterialItems: {},
      periodOnly: false,
      sortBy: [],
      activitiesAndMaterialNodesLoaded: false,
      clientWidth: 1000,
      loadMaterialNodesPromise: Promise.resolve(),
    }
  },
  computed: {
    tableHeaders() {
      const headers = []

      headers.push({
        value: 'done',
        align: 'center',
        sortable: true,
        width: '48px',
      })

      if (this.isDefaultVariant) {
        headers.push(
          {
            title: this.$t('entity.materialItem.fields.quantity'),
            value: 'quantity',
            align: 'end',
            sortable: false,
            width: '10%',
          },
          {
            title: this.$t('entity.materialItem.fields.unit'),
            value: 'unit',
            sortable: false,
            width: '15%',
          },
          {
            title: this.$t('entity.materialItem.fields.article'),
            value: 'article',
            sortable: true,
            cellClass: 'font-weight-bold',
          },
          {
            title: this.$t('entity.materialList.name'),
            value: 'listName',
            sortable: true,
            width: '20%',
          }
        )
      } else {
        headers.push({
          title: this.$t('entity.materialItem.fields.article'),
          value: 'article',
          align: 'start',
          sortable: true,
          width: 'auto',
          cellClass: 'pl-0',
        })
      }

      // Activity column only shown in period overview
      if (this.period) {
        headers.push({
          text: this.$t('entity.materialItem.fields.reference'),
          align: this.isDefaultVariant ? 'start' : 'end',
          width: this.isDefaultVariant ? '15%' : 'auto',
          value: 'lastColumn',
          sortable: true,
          sortRaw: (a, b) => a.chronologicalRank - b.chronologicalRank,
        })
      } else {
        headers.push({
          text: '',
          width: '0',
          value: 'lastColumn',
          sortable: false,
        })
      }

      return headers
    },
    materialLists() {
      return this.camp.materialLists().items.map((l) => ({
        value: l._meta.self,
        text: l.name,
      }))
    },
    materialItemsData() {
      const items = this.materialItemCollection.items
        .filter((item) => !(this.periodOnly && item.materialNode !== null))
        .map((item) => ({
          id: item.id,
          uri: item._meta.self,
          quantity: item.quantity,
          unit: item.unit,
          done: item.done,
          materialList: item.materialList,
          combinedQuantity: this.renderQuantity(item),
          article: item.article,
          listName: item.materialList ? item.materialList()?.name : '',
          entityObject: item,
          chronologicalRank: this.chronologicalRank(item),
          readonly: this.disabled || (this.period && item.materialNode), // if complete component is in period overview, disable editing of material that belongs to materialNodes (Activity material)
          rowClass: 'readonly',
        }))

      // eager add new Items
      for (const key in this.newMaterialItems) {
        const mi = this.newMaterialItems[key]
        items.push({
          id: key,
          quantity: mi.quantity,
          unit: mi.unit,
          done: mi.done ?? false,
          combinedQuantity: this.renderQuantity(mi),
          article: mi.article,
          listName: this.materialLists.find(
            (listItem) => listItem.value === mi.materialList
          ).text,
          chronologicalRank: this.activityRanks.size,
          new: true,
          serverError: mi.serverError,
          readonly: true,
          rowClass: 'new', // CSS class of new item rows
        })
      }

      return items
    },
    activityRanks() {
      if (!this.period || !this.activitiesAndMaterialNodesLoaded) return new Map()
      return rankActivitiesChronologically(this.camp.activities().items, this.period)
    },
    isDefaultVariant() {
      return this.clientWidth > 710
    },
    // Show filter just if period material is in the list
    periodFilterEnabled() {
      return this.materialItemCollection.items.some((item) => item.materialNode === null)
    },
  },
  async mounted() {
    this.clientWidth = this.$el.clientWidth

    if (this.period) {
      this.loadMaterialNodesPromise = this.loadMaterialNodes()
      await Promise.all([
        this.camp.activities().$loadItems(),
        this.loadMaterialNodesPromise,
      ])
      this.activitiesAndMaterialNodesLoaded = true
    }
  },
  methods: {
    reloadMaterialList(item) {
      return item.materialList?.().$reload()
    },
    onResize({ width }) {
      this.clientWidth = width
    },
    updateSortBy(sortBy) {
      this.sortBy = sortBy.filter(
        ({ key, order }) => key !== 'lastColumn' || order === 'asc'
      )
    },
    chronologicalRank(item) {
      const last = this.activityRanks.size
      if (last === 0 || !item.materialNode) return last
      return this.activityRanks.get(item.materialNode().root()._meta.self) ?? last
    },
    renderQuantity(item) {
      if (item.quantity && item.unit) {
        return `${item.quantity}${nbsp}${item.unit}`
      } else if (item.quantity) {
        return `${item.quantity}${nbsp}×`
      } else if (item.unit) {
        return item.unit
      } else {
        return ''
      }
    },

    add(key, data, resetForm) {
      this.newMaterialItems[key] = data

      this.postToApi(key, data)
      if (resetForm) {
        resetForm()
      }
    },

    // retry to save to API (after server error)
    retry(item) {
      this.newMaterialItems[item.id]['serverError'] = undefined

      // try to save same data again
      this.postToApi(item.id, this.newMaterialItems[item.id])
    },

    // cancel (remove) item that is not successfully stored to API
    cancel(item) {
      delete this.newMaterialItems[item.id]
    },

    postToApi(key, data) {
      // post new item to the API collection
      this.materialItemCollection
        .$post(data)
        .then(() => {
          // reload list after item has successfully been added
          this.api.reload(this.materialItemCollection).then(() => {
            this.api.reload(this.newMaterialItems[key].materialList)
            delete this.newMaterialItems[key]
          })
        })
        // catch server error
        .catch((error) => {
          this.newMaterialItems[key]['serverError'] = error
          this.toast.error(errorToMultiLineToast(error))
          Sentry.captureMessage(serverErrorToString(error))
        })
    },

    async findOneActivityByContentNode(entityObject) {
      await Promise.all([
        this.camp.activities().$loadItems(),
        this.loadMaterialNodesPromise,
      ])
      const contentNode = entityObject.materialNode()
      const root = await contentNode.$href('root')

      return this.camp.activities().items.find((activity) => {
        return activity.rootContentNode()._meta.self === root
      })
    },

    async loadMaterialNodes() {
      await this.api.get().contentTypes().$loadItems()
      const contentTypeMaterial = this.api
        .get()
        .contentTypes()
        .items.find((ct) => ct.name === 'Material')
      if (!contentTypeMaterial) {
        throw new Error('Material content type not found')
      }
      await this.api
        .get()
        .contentNodes({
          camp: this.camp._meta.self,
          contentType: contentTypeMaterial._meta.self,
        })
        .$loadItems()
    },
  },
}
</script>

<style scoped lang="scss">
.v-data-table:deep(.v-table__wrapper th),
.v-data-table:deep(.v-table__wrapper td) {
  padding: 0 2px;
}

.ec-material-table--dense.v-table:deep(.v-table__wrapper th, .v-table__wrapper td) {
  padding: 4px 2px;
  line-height: normal;
}

.v-data-table:deep(tr.new) {
  animation: backgroundHighlight 2s;
}

@keyframes backgroundHighlight {
  from {
    background: #c8ebfb;
  }
  to {
  }
}

.ec-material-table__filterbutton {
  display: inline-flex;
  align-items: center;
}
</style>
