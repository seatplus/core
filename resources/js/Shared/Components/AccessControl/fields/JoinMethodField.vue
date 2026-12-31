<template>
  <fieldset>
    <legend class="sr-only">
      {{ trans('web::access_control.join_method.label') }}
    </legend>
    <div class="grid gap-3 sm:grid-cols-2">
      <label
        v-for="method in joinMethods"
        :key="method.key"
        class="relative cursor-pointer rounded-lg border p-4 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus"
        :class="model === method.key
          ? 'border-accent-solid bg-accent-soft text-accent-soft-content'
          : 'border-line-strong text-content-muted hover:bg-surface-muted'"
      >
        <input
          v-model="model"
          type="radio"
          class="sr-only"
          :name="groupName"
          :value="method.key"
          :aria-labelledby="`${groupName}-${method.key}-label`"
          :aria-describedby="`${groupName}-${method.key}-description`"
        >
        <span
          :id="`${groupName}-${method.key}-label`"
          class="block text-sm font-medium"
          :class="{ 'text-content': model !== method.key }"
        >{{ method.label }}</span>
        <span
          :id="`${groupName}-${method.key}-description`"
          class="mt-1 block text-xs"
        >{{ method.description }}</span>
      </label>
    </div>
  </fieldset>
</template>

<script setup>
import { useId } from "vue";
import { useTranslations } from "@/composables/useTranslations";

const model = defineModel({ type: String, default: "manual" });

defineProps({
    // RoleTypeMetadata::all() — [{ key, label, description, uses_eligibility, ... }]
    joinMethods: { type: Array, default: () => [] },
});

const groupName = useId();
const { trans } = useTranslations();
</script>
