<template>
  <ComboboxField
    :id="fieldId"
    :class="[$attrs.class, { 'mt-1': ! showLabel }]"
    :style="$attrs.style"
    :model-value="selected"
    :query="term"
    :label="label"
    :hide-label="! showLabel"
    :name="label"
    :placeholder="placeholder"
    :options="visibleOptions"
    :group-label="(option) => categoryLabel(option.category ?? 'other')"
    :loading-text="http.processing ? trans('Searching…') : ''"
    :empty-text="hasAnswer ? trans('No results found') : ''"
    :error="error"
    :warning="showWarning ? trans('You have no character refresh token with required scope.') : ''"
    @update:query="onInput"
    @update:model-value="select"
  >
    <template #option="{ option, selected: isSelected }">
      <EntityBlock
        v-if="option.has_image"
        :entity="option"
        class="block truncate"
        :image-size="5"
        :name-class="isSelected ? 'font-semibold' : 'font-normal'"
      />
      <template v-else>
        {{ option.name }}
      </template>
    </template>

    <template
      v-if="showWarning && ! firstError(error)"
      #description
    >
      <div
        :id="`${fieldId}-warning`"
        class="mt-2 flex gap-3 border-l-4 border-warning-line bg-warning-surface p-4"
      >
        <ExclamationTriangleIcon
          class="h-5 w-5 shrink-0 text-warning-icon"
          aria-hidden="true"
        />
        <p class="text-sm text-warning-content">
          {{ trans('You have no character refresh token with required scope.') }}
          {{ ' ' }}
          <Link
            :href="enableEsiSearchUrl"
            class="rounded-sm font-medium underline hover:text-warning-content-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          >
            {{ trans('Upgrade one token to be able to use this search.') }}
          </Link>
        </p>
      </div>
    </template>
  </ComboboxField>
</template>

<script setup>
import { ExclamationTriangleIcon } from '@heroicons/vue/20/solid';
import { Link, useHttp } from '@inertiajs/vue3';
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { computed, ref, useId, watch } from "vue";
import EnableEsiSearchController from "@/actions/Seatplus/Web/Http/Controllers/Shared/EnableEsiSearchController";
import { esiSearch, token } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";
import { firstError } from "@/Functions/firstError";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const enableEsiSearchUrl = EnableEsiSearchController.url();

const fieldId = useId();
const term = ref('');
const selected = ref(null);
const suggestions = ref([]);
const answeredTerm = ref(null);

const hasToken = ref(null);

const http = useHttp({});
const tokenHttp = useHttp({});

// A v-model from a parent would reach the field below and receive the whole option.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    categories: {
        type: Array,
        required: true
    },
    label: {
        type: String,
        required: true
    },
    placeholder: {
        type: String,
        required: false,
        default: undefined
    },
    resetAfterSelect: {
        type: Boolean,
        required: false,
        default: false
    },
    // Set false when a parent already renders its own label for the field.
    showLabel: {
        type: Boolean,
        required: false,
        default: true
    },
    error: {
        type: [String, Array],
        required: false,
        default: ''
    },
})

const emit = defineEmits(['selected', 'selectedObject'])

const getSuggestions = async () => {

    // In case of a select, the query gets updated, we need to prevent the suggestions from showing again.
    if (term.value === _.get(selected.value, 'name') || term.value.length < 3) {
        return;
    }

    const searchedTerm = term.value;

    await http.get(esiSearch.url({ query: { search: searchedTerm, categories: props.categories } }))
        .then((result) => {
            suggestions.value = result
        }).catch((error) => {
            console.log(error)
        })

    answeredTerm.value = searchedTerm;
}

const checkToken = async () => {

    // If hasToken is null, we don't know yet if the user has a token
    if (_.isNull(hasToken.value)) {
        // check if the user has a token with required scope
        await tokenHttp.get(token.url())
            .then(response => {
                // if the user has a token, set hasToken to true
                // we don't need to check again
                // we expect the response to be a 1 or 0 and turn it into a boolean
                hasToken.value = !!response;
            }).catch(error => {
                console.log(error)
            })
    }
}

const options = computed(() => {
    return _.isArray(suggestions.value) ? suggestions.value : _.get(suggestions.value, 'data', [])
})

// The results of an earlier search would otherwise show for a term that is too short to search.
const visibleOptions = computed(() => term.value.length < 3 ? [] : options.value)

const hasAnswer = computed(() => answeredTerm.value !== null && answeredTerm.value === term.value)

function select(option) {
    selected.value = option
    emit('selected', option.id)
    emit('selectedObject', option)

    if (props.resetAfterSelect) {
        // The parent renders the choice as a pill, so clear the query for the next search.
        suggestions.value = []
        term.value = ''
        selected.value = null

        return;
    }

    // Single-select callers keep the chosen name in the box.
    term.value = option.name
}

const categoryLabels = computed(() => ({
    character: trans('Characters'),
    corporation: trans('Corporations'),
    alliance: trans('Alliances'),
    type: trans('Types'),
    inventory_type: trans('Types'),
    solar_system: trans('Solar systems'),
    region: trans('Regions'),
    other: trans('Other'),
}));

const categoryLabel = (category) => categoryLabels.value[category] ?? _.upperFirst(_.lowerCase(category));

const showWarning = computed(() => {

    if (term.value.length < 1) {
        return false;
    }

    return !_.isNull(hasToken.value) && !hasToken.value
})

function onInput(newTerm) {
    const isShorter = newTerm.length < term.value.length
    term.value = newTerm

    if (isShorter && newTerm.length < 3) {
        suggestions.value = []
        selected.value = null
        emit('selected', null)
        emit('selectedObject', null)
    }
}

watch(term, async () => {

    if (term.value === undefined) {
        return;
    }

    if (hasToken.value === false) {
        return;
    }

    await checkToken();

    if (hasToken.value === false) {
        return;
    }

    await getSuggestions();
}, { immediate: true })
</script>
