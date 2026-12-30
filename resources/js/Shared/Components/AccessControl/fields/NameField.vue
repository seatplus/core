<template>
  <div>
    <label
      :for="id"
      class="block text-sm font-medium text-content-secondary"
    >{{ trans('web::access_control.fields.name') }}</label>
    <input
      :id="id"
      v-model="model"
      type="text"
      class="mt-1 block w-full rounded-md text-sm shadow-xs"
      :class="message ? 'border-danger-line focus:border-danger-icon focus:ring-danger-icon' : 'border-line-strong focus:border-focus focus:ring-focus'"
      :aria-invalid="message ? true : undefined"
      :aria-describedby="message ? `${id}-error` : undefined"
      @keyup.enter="emit('enter')"
    >
    <p
      v-if="message"
      :id="`${id}-error`"
      class="mt-1 text-sm text-danger-content"
    >
      {{ message }}
    </p>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { firstError } from "@/Functions/firstError";
import { useTranslations } from "@/composables/useTranslations";

const model = defineModel({ type: String, default: "" });

const props = defineProps({
    error: { type: [String, Array], default: null },
    id: { type: String, default: "role-name" },
});

const emit = defineEmits(["enter"]);

const { trans } = useTranslations();

const message = computed(() => firstError(props.error));
</script>
