<template>
  <div class="md:grid md:grid-cols-3 md:gap-6">
    <div>
      <h2 class="text-lg font-medium leading-6 text-content wrap-break-word">
        {{ heading }}
      </h2>
      <p class="mt-1 text-sm text-content-muted">
        This location could not be resolved via ESI. Choose the suggestion that fits best.
      </p>
    </div>

    <div class="mt-4 overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line md:col-span-2 md:mt-0">
      <div class="p-4 sm:p-6">
        <RadioListWithDescription
          :key="listVersion"
          :model-value="chosenIndex"
          :options="options"
          :title="`Suggestions for ${heading}`"
          @update:model-value="(index) => form.id = options[index].id"
        />
        <p
          v-if="form.errors.id"
          class="mt-2 text-sm text-danger-content"
          role="alert"
        >
          {{ firstError(form.errors.id) }}
        </p>
      </div>
      <div class="bg-surface-muted px-4 py-3 text-right sm:px-6">
        <Button
          variant="primary"
          :is-inertia-button="false"
          :disabled="chosenIndex === null || form.processing"
          @click="submit"
        >
          Save
        </Button>
      </div>
    </div>
  </div>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import RadioListWithDescription from "@/Shared/Layout/RadioListWithDescription.vue";
import { useForm } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { firstError } from "@/Functions/firstError";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";
import { acceptSuggestion } from "@/actions/Seatplus/Web/Http/Controllers/Shared/ManualLocationController";

const { fromNow } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    location: {
        required: true,
        type: Object
    }
})

const emit = defineEmits(['onSubmittedSuggestion'])

const form = useForm({
  id: null,
  location_id: props.location.location_id
})

function submit() {
  form.post(acceptSuggestion.url(), {
    onSuccess: () => emit('onSubmittedSuggestion')
  })
}

const options = computed(() => props.location.data.map((suggestion) => ({
  id: suggestion.id,
  title: nameWithSystem(suggestion),
  description: trans('Submitted by :name :time', {
    name: submitter(suggestion.user),
    time: fromNow(suggestion.created_at),
  })
})))

const chosenIndex = computed(() => {
  const index = _.findIndex(options.value, { id: form.id })

  return index === -1 ? null : index
})

const heading = computed(() => {
  const { selected, location_id } = props.location

  return `${selected ? nameWithSystem(selected) : 'Unknown'} (${location_id})`
})

function nameWithSystem(suggestion) {
  return _.compact([suggestion.system?.name, suggestion.name]).join(' - ')
}

function submitter(user) {
  const mainCharacter = user?.main_character?.name
  const otherCharacters = _.map(user?.characters, 'name').filter((name) => name !== mainCharacter)

  return (mainCharacter ?? trans('an unknown user')) + (otherCharacters.length > 0 ? ` (${otherCharacters.join(', ')})` : '')
}

watch(() => props.location.selected?.id, (selectedId) => {
  if (selectedId)
    form.id = selectedId
}, { immediate: true })

// The radio list copies its choice once, so new options need a new list.
const listVersion = ref(0)
watch(options, () => listVersion.value++)
</script>
