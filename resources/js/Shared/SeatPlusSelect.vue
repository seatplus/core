<template>
  <div>
    <div class="mt-1 relative rounded-md shadow-xs">
      <!-- hand-built: plugins may still use it, new code takes SelectField -->
      <select
        :id="id"
        v-model="selection"
        class="block w-full rounded-md sm:text-sm"
        :class="error ? 'pr-16 border-danger-line text-danger-content focus:border-danger-solid focus:ring-danger-solid' : 'border-line-strong focus:border-focus focus:ring-focus'"
        :aria-invalid="Boolean(error)"
        :aria-describedby="error ? `${id}-error` : undefined"
      >
        <option
          value=""
          disabled
          selected
        >
          {{ trans('Select your option') }}
        </option>
        <slot />
      </select>
      <div
        v-if="error"
        class="absolute inset-y-0 right-9 flex items-center pointer-events-none"
      >
        <ExclamationCircleIcon
          class="h-5 w-5 text-danger-icon"
          aria-hidden="true"
        />
      </div>
    </div>
    <p
      v-if="error"
      :id="`${id}-error`"
      class="mt-2 text-sm text-danger-content"
    >
      {{ error }}
    </p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { usePage } from "@inertiajs/vue3";
import { ExclamationCircleIcon } from "@heroicons/vue/20/solid";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: null,
    },
    id: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue']);

const page = usePage();

const selection = ref(props.modelValue)

const error = computed(() => _.get(page, `props.errors[${props.id}][0]`))

watch(selection, (newValue) => {
    emit('update:modelValue', newValue)
})

watch(() => props.modelValue, (newValue) => {
    selection.value = newValue
})
</script>
