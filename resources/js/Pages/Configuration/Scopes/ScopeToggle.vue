<template>
  <SwitchGroup
    as="div"
    class="flex items-center"
  >
    <SimpleToggle
      :model-value="enabled"
      @update:model-value="toggle"
    />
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
import { SwitchGroup, SwitchLabel } from '@headlessui/vue'
import SimpleToggle from '@/Shared/SimpleToggle.vue'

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
