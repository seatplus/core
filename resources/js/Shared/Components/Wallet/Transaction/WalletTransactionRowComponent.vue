<template>
  <li
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="grid grid-cols-2 sm:grid-cols-12 sm:gap-x-0 sm:gap-y-1 grid-flow-row text-sm text-content-secondary focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2">
      <label class="block text-sm text-content-muted sm:hidden">
        Date
      </label>
      <Time :timestamp="entry.date" />
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2 truncate">
      <span class="sr-only">Brought or Sold</span>
      {{ entry.is_buy ? 'Bought' : 'Sold' }}
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center truncate col-span-1 sm:col-span-5">
      <label class="block text-sm text-content-muted sm:hidden">
        Type
      </label>
      <div
        v-if="entry.type"
        class="flex items-center"
      >
        <div class="shrink-0">
          <EveImage
            :object="entry.type"
            :size="256"
            tailwind_class="h-12 w-12 rounded-full"
          />
        </div>
        <div class="ml-4 min-w-0">
          <h3 class="leading-6 font-medium text-content truncate">
            {{ entry.type.name }}
          </h3>
          <p
            v-if="entry.type.group || entry.type.category"
            class="text-sm text-content-muted truncate"
          >
            {{ getTypeDescription }}
          </p>
        </div>
      </div>
    </div>
    <div class="px-3 py-4 sm:py-1 self-center wrap-anywhere col-span-1 sm:col-span-2 text-right font-medium tabular-nums text-content">
      <label class="block text-sm text-content-muted sm:hidden">
        Total
      </label>
      {{ formatNumber(entry.quantity * entry.unit_price) }}
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center truncate text-right col-span-2 sm:col-span-1">
      <span class="sr-only">Expand</span>
      <button
        type="button"
        :class="[expanded ? 'text-content-secondary bg-surface-strong hover:text-content': 'text-content-muted hover:text-content-secondary','inline-flex items-center p-1 border border-transparent rounded-full shadow-xs focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-offset-surface-raised focus:ring-focus', 'transition ease-in-out duration-200']"
        @click="toggle"
      >
        <svg
          :class="['h-5 w-5 transform transition ease-in-out duration-200', expanded ? 'rotate-180' : 'rotate-0']"
          xmlns="http://www.w3.org/2000/svg"
          viewBox="0 0 20 20"
          fill="currentColor"
        >
          <path
            fill-rule="evenodd"
            d="M14.707 12.707a1 1 0 01-1.414 0L10 9.414l-3.293 3.293a1 1 0 01-1.414-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 010 1.414z"
            clip-rule="evenodd"
          />
        </svg>
      </button>
    </div>
    <ExtendedWalletTransactionRowComponent
      v-if="expanded"
      class="col-span-2 sm:col-span-12 px-6 sm:px-3 py-4 sm:py-1"
      :entry="entry"
    />
  </li>
</template>

<script setup>
import { computed, ref } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import Time from "@/Shared/Time.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import ExtendedWalletTransactionRowComponent from "./ExtendedWalletTransactionRowComponent.vue";

const { formatNumber } = useLocaleFormat()

const props = defineProps({
    entry: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
});

const expanded = ref(false)

const getTypeDescription = computed(() => {
    let group_name = _.get(props.entry.type, 'group.name')
    let category_name = _.get(props.entry.type, 'entry.type.category.name')

    if (_.isUndefined(group_name))
        return ''

    if(_.isUndefined(category_name))
        return group_name

    return group_name + ' | ' + category_name
})

function toggle() {
    expanded.value = !expanded.value
}
</script>

<style scoped>

</style>
