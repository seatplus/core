<template>
  <div class="space-y-6">
    <PageHeader
      :page-title="pageTitle"
      :breadcrumbs="breadcrumbs"
    >
      <template #primary>
        <Button
          variant="primary"
          :href="createScopesUrl"
          method="post"
          :data="{selectedScopes: selected_scopes, selectedEntities: submittedEntities, type: type}"
        >
          {{ trans('Save') }}
        </Button>
      </template>
      <template
        v-if="!creationMode"
        #secondary
      >
        <Button
          :href="deleteScopesUrl"
          method="delete"
          variant="danger-secondary"
        >
          {{ trans('Delete') }}
        </Button>
      </template>
    </PageHeader>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
      <Card class="sm:col-span-2">
        <EsiMultiselect
          v-if="creationMode && !isGlobal"
          v-model="selectedEntities"
          :categories="['corporation', 'alliance']"
          :label="trans('Search for Corporation or Alliance')"
          :placeholder="trans('corporation or alliance name')"
        />
        <div
          v-else
          class="flex items-center gap-4"
        >
          <GlobeAltIcon
            v-if="isGlobal"
            class="h-12 w-12 shrink-0 text-content-subtle"
            aria-hidden="true"
          />
          <EveImage
            v-else
            :size="128"
            :object="object"
            class="shrink-0"
          />
          <SectionHeading class="min-w-0">
            {{ isGlobal ? trans('Global SSO Scopes') : object.name }}
          </SectionHeading>
        </div>

        <div class="mt-6 grid gap-8 border-t border-line pt-6 md:grid-cols-2">
          <CharacterScopes
            v-model:selected-scopes="selected_scopes"
            :scopes="available_scopes.character"
          />
          <CorporationScopes
            v-model:selected-scopes="selected_scopes"
            :scopes="available_scopes.corporation"
          />
        </div>
        <div
          v-if="errors.length > 0"
          class="mt-6 space-y-1 text-sm text-danger-content"
          role="alert"
        >
          <p
            v-for="error in errors"
            :key="error"
          >
            {{ error }}
          </p>
        </div>
      </Card>
      <div class="sm:col-span-2 lg:col-span-1">
        <RadioListWithDescription
          v-model="selectedModula"
          :options="translatedOptions"
          :title="trans('Scope')"
          class="overflow-hidden shadow-sm rounded-lg"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import { usePage } from '@inertiajs/vue3';
import { GlobeAltIcon } from "@heroicons/vue/24/outline";
import CharacterScopes from "./CharacterScopes.vue"
import CorporationScopes from "./CorporationScopes.vue"
import EveImage from "@/Shared/EveImage.vue"
import EsiMultiselect from "@/Shared/Components/EsiMultiselect.vue";
import Button from "@/Shared/Layout/Button.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import RadioListWithDescription from "@/Shared/Layout/RadioListWithDescription.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { firstError } from "@/Functions/firstError";
import OverviewController from "@/actions/Seatplus/Web/Http/Controllers/Configuration/SsoSettings/OverviewController";
import { create as createScopes, deleteSsoScopeSetting } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/SsoSettings/SsoSettingsController";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    available_scopes: {
        type: Object,
        required: true
    },
    entity: {
        type: Object,
        required: false,
        default: function () {return {}}
    },
    options: {
        type: Array,
        required: true
    }
});

const { trans } = useTranslations()

const page = usePage()

const selectedEntities = ref([])
const selected_scopes = ref(_.toArray(_.get(props.entity, 'selected_scopes', {})))
const creationMode = page.props.activeSidebarElement === 'view.create.scopes'
const selectedModula = ref(0)

const object = computed(() => {

    if(_.isUndefined(props.entity.morphable))
        return {}

    const object =  {
        name: props.entity.morphable.name,
        id: props.entity.morphable_id
    }

    props.entity.morphable.corporation_id
        ? object.corporation_id = props.entity.morphable.corporation_id
        : object.alliance_id = props.entity.morphable.alliance_id

    return object
})

const createScopesUrl = computed(() => createScopes.url())

const deleteScopesUrl = computed(() => deleteSsoScopeSetting.url(object.value.id))

// The title is the value that gets saved, so only the list shows it translated.
const translatedOptions = computed(() => props.options.map((option) => ({
    ...option,
    title: {
        default: trans('default'),
        user: trans('user'),
        global: trans('global'),
    }[option.title] ?? option.title,
})))

const type = computed(() => props.options[selectedModula.value].title)

const isGlobal = computed(() => props.options[selectedModula.value].title === 'global')

// The search is hidden for global scopes, so an earlier choice must not be saved.
const submittedEntities = computed(() => creationMode && isGlobal.value ? [] : selectedEntities.value)

const errors = computed(() => _.compact([
    firstError(page.props.errors?.selectedScopes),
    firstError(page.props.errors?.selectedEntities),
]))

const breadcrumbs = computed(() => [{ name: trans('SSO Settings'), route: OverviewController.url() }])

const pageTitle = computed(() => creationMode ? trans('Create Scope Settings') : trans('Edit Scope Settings'))

selectedModula.value = creationMode ? 0 : _.findIndex(props.options, {'title': props.entity?.type});

onMounted(() => {
    if (_.isUndefined(props.entity.selected_scopes)) {
        return
    }

    // The installation-wide entry has no morphable. An empty selection is exactly what tells
    // UpdateOrCreateSsoSettings to write the row matched on a null morph; synthesising an entity
    // from it instead sent a null id down the per-entity branch, which threw a TypeError (#1387)
    // and left the global scopes unchanged.
    if (_.isNil(props.entity.morphable_id)) {
        return
    }

    selectedEntities.value = [{
        id: props.entity.morphable_id,
        name: _.get(props.entity, 'morphable.name'),
        // `category`, not `type`: the server reads Arr::get($entity, 'category'). `type` is the
        // requirement level (default/user/global) and means something else entirely — sending it
        // under that key left the category null, so every edit was silently skipped.
        category: props.entity.morphable_type === "Seatplus\\Eveapi\\Models\\Corporation\\CorporationInfo" ? 'corporation' : 'alliance'
    }]
})
</script>
