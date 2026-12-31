<template>
  <SwitchGroup
    as="div"
    class="flex items-center"
  >
    <Switch
      :model-value="enabled"
      class="inline-flex shrink-0 items-center h-6 w-11 border-2 rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
      :class="enabled ? 'border-transparent bg-accent-solid' : 'border-content-muted bg-surface'"
      @update:model-value="toggle"
    >
      <span
        aria-hidden="true"
        class="h-4 w-4 rounded-full transition ease-in-out duration-200"
        :class="enabled ? 'translate-x-5.5 bg-solid-content' : 'translate-x-0.5 bg-content-muted'"
      />
    </Switch>
    <SwitchLabel
      as="span"
      class="ml-3 cursor-pointer text-sm font-medium text-content"
    >
      {{ scope.text }}
    </SwitchLabel>
  </SwitchGroup>
</template>

<script setup>
import { computed } from 'vue'
import { Switch, SwitchGroup, SwitchLabel } from '@headlessui/vue'

const props = defineProps({
    scope: {
        type: Object,
        required: true
    },
    selected: {
        type: Array,
        required: false,
        default: () => []
    }
});

const emit = defineEmits(['update:selected']);

const enabled = computed(() => props.scope.value.every(scope => props.selected.includes(scope)))

function toggle(isEnabled) {
    emit('update:selected', isEnabled
        ? _.union(props.selected, props.scope.value)
        : _.uniq(_.difference(props.selected, props.scope.value)))
}
</script>
