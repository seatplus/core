<template>
  <Settings>
    <AppHead :app-title="trans('SSO Settings')" />
    <ul class="divide-y divide-line">
      <WideListElement
        v-if="hasGlobalScopes"
        :url="globalScopesUrl"
      >
        <template #avatar>
          <GlobeAltIcon
            class="h-12 w-12 text-content-subtle"
            aria-hidden="true"
          />
        </template>
        <template #upper_left>
          {{ trans('Global SSO Scopes') }}
        </template>
        <template #navigation>
          <ChevronRightIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
      <WideListElement
        v-for="entry in entities"
        :key="entry.selectedEntity.id"
        :url="scopesSettingsUrl(entry.selectedEntity.id)"
      >
        <template #avatar>
          <EveImage
            :object="entry.selectedEntity"
            :size="128"
          />
        </template>
        <template #upper_left>
          {{ entry.selectedEntity.name }}
        </template>
        <template #navigation>
          <ChevronRightIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
      <WideListElement :url="createScopesViewUrl">
        <template #avatar>
          <DocumentPlusIcon
            class="mx-2 h-8 w-8 text-content-subtle"
            aria-hidden="true"
          />
        </template>
        <template #upper_left>
          {{ trans('Create SSO setting') }}
        </template>
        <template #navigation>
          <ChevronRightIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
    </ul>
  </Settings>
</template>

<script setup>
import { computed } from "vue";
import { ChevronRightIcon } from "@heroicons/vue/20/solid";
import { DocumentPlusIcon, GlobeAltIcon } from "@heroicons/vue/24/outline";
import Settings from "@/Pages/Configuration/Settings.vue"
import WideListElement from "@/Shared/WideListElement.vue"
import EveImage from "@/Shared/EveImage.vue"
import AppHead from "@/Shared/AppHead.vue";
// SsoSettingsController@index is mapped to three route names; @/actions can't tell them
// apart, so use the @/routes named-route helpers.
import { scopes as viewGlobalScopes } from "@/routes/view/global";
import { settings as viewScopesSettings } from "@/routes/view/scopes";
import { scopes as viewCreateScopes } from "@/routes/view/create";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    available_scopes: {
        type: Object,
        required: true
    },
    entries: {
        type: Array,
        required: true
    },
});

const { trans } = useTranslations()

const entities = computed(() => _.filter(props.entries, (entry) => entry.selectedEntity.id))

const hasGlobalScopes = computed(() => _.size(entities.value) !== _.size(props.entries))

const globalScopesUrl = computed(() => viewGlobalScopes.url())

const createScopesViewUrl = computed(() => viewCreateScopes.url())

function scopesSettingsUrl(entityId) {
    return viewScopesSettings.url(entityId)
}
</script>
