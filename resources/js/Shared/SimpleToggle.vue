<template>
  <Switch
    ref="toggle"
    :model-value="modelValue"
    :class="modelValue ? ['border-transparent', bgClass] : 'border-content-muted bg-surface'"
    class="inline-flex shrink-0 items-center h-6 w-11 border-2 rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <span
      aria-hidden="true"
      :class="modelValue ? 'translate-x-5.5 bg-solid-content' : 'translate-x-0.5 bg-content-muted'"
      class="h-4 w-4 rounded-full transition ease-in-out duration-200"
    />
  </Switch>
</template>

<script setup>
import { ref, useAttrs, watchPostEffect } from "vue";
import { Switch } from "@headlessui/vue";

defineProps({
    bgClass: {
        type: String,
        default: 'bg-accent-solid'
    },
    modelValue: {
        type: Boolean,
        default: false
    }
});

defineEmits(['update:modelValue']);

const attrs = useAttrs();
const toggle = ref(null);

// Switch drops these attributes unless they come from a SwitchGroup.
watchPostEffect(() => {
    for (const name of ['aria-labelledby', 'aria-describedby']) {
        if (attrs[name]) {
            toggle.value?.$el?.setAttribute(name, attrs[name]);
        }
    }
});
</script>
