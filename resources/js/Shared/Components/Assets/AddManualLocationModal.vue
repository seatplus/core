<template>
  <ModalWithFooter v-model="open">
    <template #symbol>
      <div class="mx-auto shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-accent-soft sm:mx-0 sm:h-10 sm:w-10">
        <MapPinIcon
          class="h-6 w-6 text-accent"
          aria-hidden="true"
        />
      </div>
    </template>
    <template #title>
      <span>{{ trans('Add location information for unknown structure (:id)', { id: location_id }) }}</span>
    </template>
    <template #description>
      <div class="space-y-4">
        <TextField
          id="location_name"
          v-model="form.name"
          name="location_name"
          :label="trans('Structure name')"
          :placeholder="trans('Structure name')"
          :error="form.errors.name"
        />

        <EsiAutosuggest
          :placeholder="trans('Search for a solar system')"
          :categories="['solar_system']"
          :label="trans('Solar system')"
          :error="form.errors.solar_system_id"
          @selected="(id) => form.solar_system_id = id"
        />

        <div
          v-if="form.errors.location_id"
          id="location_id-error"
          role="alert"
          class="text-sm text-danger-content"
        >
          {{ form.errors.location_id.find(Boolean) }}
        </div>
      </div>
    </template>
    <template #buttons>
      <Button
        variant="primary"
        :disabled="form.processing"
        class="w-full sm:w-auto"
        @click="submit()"
      >
        {{ trans('Submit') }}
      </Button>
    </template>
  </ModalWithFooter>
</template>

<script setup>
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import { ref, watch } from "vue";
import { MapPinIcon } from "@heroicons/vue/24/outline";
import Button from "@/Shared/Layout/Button.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import EsiAutosuggest from "@/Shared/Components/EsiAutosuggest.vue";
import {useForm} from "@inertiajs/vue3";
import { create as createManualLocation } from "@/actions/Seatplus/Web/Http/Controllers/Shared/ManualLocationController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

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
            open.value = false
        }
    })
}
</script>
