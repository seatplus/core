<template>
  <ModalWithFooter v-model="open">
    <template #symbol>
      <div class="mx-auto shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-accent-soft sm:mx-0 sm:h-10 sm:w-10">
        <MapPinIcon
          class="h-6 w-6 text-accent-soft-icon"
          aria-hidden="true"
        />
      </div>
    </template>
    <template #title>
      <span>Add location information for unknown structure ({{ location_id }})</span>
    </template>
    <template #description>
      <div class="space-y-4">
        <div>
          <label
            for="location_name"
            class="block text-sm font-medium text-content-secondary"
          >Structure name</label>
          <div class="mt-1 relative shadow-xs rounded-md">
            <input
              id="location_name"
              v-model="form.name"
              type="text"
              name="location_name"
              :class="form.errors.name ? 'border-danger-line text-danger-content focus:border-danger-solid focus:ring-danger-solid' : 'border-line-strong focus:border-focus focus:ring-focus'"
              class="block w-full rounded-md pr-10 sm:text-sm"
              :aria-invalid="form.errors.name ? true : undefined"
              :aria-describedby="form.errors.name ? 'location_name-error' : undefined"
              placeholder="Structure name"
            >
            <div
              v-if="form.errors.name"
              class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none"
            >
              <ExclamationCircleIcon
                class="h-5 w-5 text-danger-icon"
                aria-hidden="true"
              />
            </div>
          </div>
          <div
            v-if="form.errors.name"
            id="location_name-error"
            class="mt-2 text-sm text-danger-content"
          >
            {{ form.errors.name.find(Boolean) }}
          </div>
        </div>

        <EsiAutosuggest
          v-model="form.solar_system_id"
          placeholder="Search for a solar system"
          :categories="['solar_system']"
          label="Solar system"
          @selected="(id) => form.solar_system_id = id"
        />

        <div
          v-if="form.errors.solar_system_id"
          id="solar_system-error"
          class="mt-2 text-sm text-danger-content"
        >
          {{ form.errors.solar_system_id.find(Boolean) }}
        </div>

        <div
          v-if="form.errors.location_id"
          id="location_id-error"
          class="mt-2 text-sm text-danger-content"
        >
          {{ form.errors.location_id.find(Boolean) }}
        </div>
      </div>
    </template>
    <template #buttons>
      <Button
        variant="primary"
        :is-inertia-button="false"
        :disabled="form.processing"
        class="w-full sm:w-auto"
        @click="submit()"
      >
        Submit
      </Button>
    </template>
  </ModalWithFooter>
</template>

<script setup>
import { ref, watch } from "vue";
import { ExclamationCircleIcon } from "@heroicons/vue/20/solid";
import { MapPinIcon } from "@heroicons/vue/24/outline";
import Button from "@/Shared/Layout/Button.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import EsiAutosuggest from "@/Shared/Components/EsiAutosuggest.vue";
import {useForm} from "@inertiajs/vue3";
import { create as createManualLocation } from "@/actions/Seatplus/Web/Http/Controllers/Shared/ManualLocationController";

const props = defineProps({
    modelValue: {
        type: Boolean,
        required: true
    },
    // eslint-disable-next-line vue/prop-name-casing -- mirrors the location_id passed by asset rows; renaming is non-functional churn
    location_id: {
        required: true,
        type: Number
    }
});

const emit = defineEmits(['update:modelValue']);

const open = ref(props.modelValue)
const query = ref('')
const suggestions = ref([])
const form = useForm({
    name: '',
    solar_system_id: null,
})

watch(() => props.modelValue, (newVal) => {
    open.value = newVal
})

watch(open, (newVal) => {
    emit('update:modelValue', newVal)
})

function submit() {
    form.transform((data) => ({
        ...data,
        location_id: props.location_id
    })).post(createManualLocation.url(), {
        onSuccess: () => {
            form.reset()
            suggestions.value = []
            query.value = ''
            open.value = false
        }
    })
}
</script>
