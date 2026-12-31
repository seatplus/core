<template>
  <RadioGroup v-model="model">
    <RadioGroupLabel
      as="span"
      class="sr-only"
    >
      {{ trans('web::access_control.join_method.label') }}
    </RadioGroupLabel>
    <div class="grid gap-3 sm:grid-cols-2">
      <RadioGroupOption
        v-for="method in joinMethods"
        :key="method.key"
        v-slot="{ checked }"
        as="template"
        :value="method.key"
      >
        <div
          class="cursor-pointer rounded-lg border p-4 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :class="checked
            ? 'border-accent-solid bg-accent-soft text-accent-soft-content'
            : 'border-line-strong text-content-muted hover:bg-surface-muted'"
        >
          <RadioGroupLabel
            as="span"
            class="block text-sm font-medium"
            :class="{ 'text-content': ! checked }"
          >
            {{ method.label }}
          </RadioGroupLabel>
          <RadioGroupDescription
            as="span"
            class="mt-1 block text-xs"
          >
            {{ method.description }}
          </RadioGroupDescription>
        </div>
      </RadioGroupOption>
    </div>
  </RadioGroup>
</template>

<script setup>
import { RadioGroup, RadioGroupDescription, RadioGroupLabel, RadioGroupOption } from "@headlessui/vue";
import { useTranslations } from "@/composables/useTranslations";

const model = defineModel({ type: String, default: "manual" });

defineProps({
    // RoleTypeMetadata::all() — [{ key, label, description, uses_eligibility, ... }]
    joinMethods: { type: Array, default: () => [] },
});

const { trans } = useTranslations();
</script>
