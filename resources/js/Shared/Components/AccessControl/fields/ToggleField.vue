<template>
  <div class="flex items-center gap-3">
    <SimpleToggle
      :id="id"
      v-model="model"
      :aria-labelledby="`${id}-label`"
      :aria-describedby="`${id}-help`"
    />
    <label
      :for="id"
      class="cursor-pointer text-sm"
    >
      <span
        :id="`${id}-label`"
        class="block font-medium text-content"
      >{{ label }}</span>
      <span
        :id="`${id}-help`"
        class="block text-content-muted"
      >{{ help }}</span>
    </label>
  </div>
</template>

<script setup>
import { useId } from "vue";
import SimpleToggle from "@/Shared/SimpleToggle.vue";

const model = defineModel({ type: Boolean, default: false });

defineProps({
    label: { type: String, required: true },
    help: { type: String, required: true },
});

const id = useId();
</script>
