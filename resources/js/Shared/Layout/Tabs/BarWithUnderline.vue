<template>
  <div>
    <SelectField
      class="sm:hidden"
      :label="trans('Select a list')"
      hide-label
      :model-value="activeTab.id"
      @update:model-value="(id) => select(tabs.find((tab) => tab.id === id))"
    >
      <option
        v-for="tab in tabs"
        :key="tab.id"
        :value="tab.id"
      >
        {{ tab.name }}
      </option>
    </SelectField>
    <div class="hidden sm:block">
      <nav
        class="isolate flex divide-x divide-line rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line"
        :aria-label="trans('Tabs')"
      >
        <div
          v-for="tab in tabs"
          :key="tab.id"
          class="group min-w-0 flex-1"
        >
          <button
            type="button"
            :class="[isActive(tab) ? 'text-content' : 'text-content-muted hover:text-content-secondary', 'relative h-full w-full cursor-pointer overflow-hidden p-4 text-center text-sm font-medium group-first:rounded-l-lg group-last:rounded-r-lg hover:bg-surface-muted focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus']"
            :aria-current="isActive(tab) ? 'true' : undefined"
            @click="select(tab)"
          >
            {{ tab.name }}
            <span
              v-if="isActive(tab)"
              aria-hidden="true"
              class="absolute inset-x-0 bottom-0 h-0.5 bg-accent-solid"
            />
          </button>
        </div>
      </nav>
    </div>
  </div>
</template>

<script>
import {useValidateObject} from "@/Functions/useValidateObject";

let schema = {
    id: value => _.isInteger(value),
    name: value => _.isString(value),
}

schema.id.required = true
schema.name.required = true
</script>

<script setup>
import {ref} from "vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    tabs: {
        type: Array,
        required: true,
        validator: tabs => _.chain(tabs)
            .map(tab => useValidateObject(tab, schema))
            .filter()
            .value()
            .length === tabs.length
    },
});

const emit = defineEmits(['select']);

const { trans } = useTranslations()

const activeTab = ref(props.tabs[0])

const isActive = (entry) => _.isEqual(entry, activeTab.value)
const select = (tab) => {
    emit('select', tab)
    activeTab.value = tab
}
</script>
