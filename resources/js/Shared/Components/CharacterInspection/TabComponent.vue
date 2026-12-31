<template>
  <div class="space-y-4">
    <div>
      <div class="sm:hidden">
        <SelectField
          id="tabs"
          v-model="active_element"
          name="tabs"
          :label="trans('Select a tab')"
          hide-label
        >
          <option
            v-for="tab in tabs"
            :key="tab.id"
            :value="tab.id"
          >
            {{ tab.label }}
          </option>
        </SelectField>
      </div>
      <nav
        class="hidden sm:flex flex-wrap gap-x-4 gap-y-2"
        :aria-label="trans('Inspection')"
      >
        <!-- hand-built: a tab, not a button that acts -->
        <button
          v-for="tab in tabs"
          :key="tab.id"
          type="button"
          :data-tab="tab.id"
          class="px-3 py-2 font-medium text-sm rounded-md cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :class="isActive(tab.id) ? 'bg-accent-soft text-accent-soft-content' : 'text-content-muted hover:text-content-secondary'"
          :aria-current="isActive(tab.id) ? 'true' : undefined"
          @click="active_element = tab.id"
        >
          {{ tab.label }}
        </button>
      </nav>
    </div>
    <LogTab
      v-if="isActive('Log')"
      :application="application"
    />
    <div
      v-if="isActive('Assets')"
      class="space-y-4"
    >
      <AssetTab
        :watchlist="watchlist"
        :location-url="locationUrl"
      />
    </div>
    <div
      v-if="isActive('Contracts')"
      class="space-y-4"
    >
      <ContractTab
        :watchlist="watchlist"
        :character-ids="characterIds"
      />
    </div>
    <div
      v-if="isActive('Wallets')"
      class="space-y-4"
    >
      <WalletTab :character-ids="characterIds" />
    </div>
    <div
      v-if="isActive('Contacts')"
      class="space-y-4"
    >
      <DeferredContent data="contacts">
        <CharacterContactsComponent
          v-for="character in recruit.characters"
          :key="'character.contact:' + character.character_id"
          :character="character"
          :contacts="contactsFor(character.character_id)"
          :corporation_id="targetCorporation.corporation_id"
          :alliance_id="targetCorporation.alliance_id"
        />
      </DeferredContent>
    </div>
    <div
      v-if="isActive('Corporation History')"
      class="space-y-4"
    >
      <CorporationHistoryComponent
        v-for="character in recruit.characters"
        :key="'corporation.history:' + character.character_id"
        :character="character"
      />
    </div>
    <div
      v-if="isActive('Skills')"
      class="space-y-4"
    >
      <DeferredContent :data="['skills', 'skillQueue']">
        <SkillsComponent
          v-for="character in recruit.characters"
          :key="'character.skills:' + character.character_id"
          :character-id="character.character_id"
          :skills="skillsFor(character.character_id)"
          :skill-queue="skillQueueFor(character.character_id)"
        />
      </DeferredContent>
    </div>
    <div
      v-if="isActive('Mails')"
    >
      <MobileMailList
        :character-ids="characterIds"
      />
    </div>
  </div>
</template>

<script setup>
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import { computed, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import CorporationHistoryComponent from "@/Shared/Components/Character/CorporationHistoryComponent.vue";
import SkillsComponent from "@/Shared/Components/Skills/SkillsComponent.vue";
import MobileMailList from "@/Shared/Components/Mails/MobileMailList.vue";
import CharacterContactsComponent from "@/Shared/Components/Contacts/CharacterContactsComponent.vue";
import AssetTab from "./Tabs/AssetTab.vue";
import ContractTab from "./Tabs/ContractTab.vue";
import LogTab from "./Tabs/LogTab.vue";
import WalletTab from "./Tabs/WalletTab.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    recruit: {
        type: Object,
        required: true
    },
    watchlist: {
        type: Object,
        required: true
    },
    targetCorporation: {
        type: Object,
        required: false,
        default: null
    },
    application: {
        type: Object,
        required: false,
        default: null
    },
    // (location_id, options) => URL of the location's items, scoped to the inspected characters.
    locationUrl: {
        type: Function,
        required: true
    }
});

const page = usePage();

const tabs = computed(() => [
    ...(props.application ? [{ id: 'Log', label: trans('Log') }] : []),
    { id: 'Assets', label: trans('Assets') },
    { id: 'Contracts', label: trans('Contracts') },
    { id: 'Wallets', label: trans('Wallets') },
    { id: 'Contacts', label: trans('Contacts') },
    { id: 'Corporation History', label: trans('Corporation History') },
    { id: 'Skills', label: trans('Skills') },
    { id: 'Mails', label: trans('Mails') },
])

const active_element = ref(tabs.value[0].id)

const characterIds = computed(() => _.map(props.recruit.characters, character => character.character_id))

function isActive(entry) {
    return entry === active_element.value
}

// Skills and contacts arrive as deferred page props keyed by character_id (built by
// CharacterInspectionScrollProps), so read them off the page rather than threading them through.
function skillsFor(characterId) {
    return _.get(page.props, ['skills', characterId], [])
}

function skillQueueFor(characterId) {
    return _.get(page.props, ['skillQueue', characterId], [])
}

function contactsFor(characterId) {
    return _.get(page.props, ['contacts', characterId], [])
}
</script>
