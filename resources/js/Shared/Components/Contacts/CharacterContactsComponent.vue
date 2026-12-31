<template>
  <CardWithHeader>
    <template #header>
      <div class="flex flex-col gap-4 sm:flex-row">
        <EntityBlock
          class="grow"
          :entity="character"
        />
        <div>
          <div class="text-sm text-content-muted sm:text-right">
            {{ trans('Contacts') }}
          </div>
          <SimpleInlineList
            v-if="contacts.length > 0"
            :key="character.character_id"
            v-model="selected_filter"
            :legend="trans('Filter contacts')"
            :options="options"
          />
        </div>
      </div>
    </template>
    <div class="relative max-h-96 overflow-y-auto">
      <EmptyState
        v-if="filteredContacts.length === 0"
        :title="trans('No contacts')"
      />

      <template v-else>
        <div class="sticky top-0 z-10 hidden grid-cols-12 items-end border-b border-line bg-surface-muted px-3 text-sm font-medium text-content-muted sm:grid">
          <div class="col-span-4 px-3 py-1">
            {{ trans('Contact') }}
          </div>
          <div class="col-span-2 px-3 py-1">
            {{ trans('Labels') }}
          </div>
          <div class="col-span-2 px-3 py-1 text-right">
            {{ trans('Standing') }}
          </div>
          <div class="col-span-2 px-3 py-1 text-right">
            {{ trans('Corporation standing') }}
          </div>
          <div class="col-span-2 px-3 py-1 text-right">
            {{ trans('Alliance standing') }}
          </div>
        </div>
        <ul class="divide-y divide-line">
          <CharacterContactsRowComponent
            v-for="entry in filteredContacts"
            :key="entry.contact_id"
            :entry="entry"
          />
        </ul>
      </template>
    </div>
  </CardWithHeader>
</template>

<script setup>
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import CharacterContactsRowComponent from "./CharacterContactsRowComponent.vue";
import SimpleInlineList from "../../Layout/SimpleInlineList.vue";
import { computed, ref } from "vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    character: {
        required: true,
        type: Object
    },
    contacts: {
        type: Array,
        default: () => []
    },
});

const selected_filter = ref('all')
const options = computed(() => [
    {id: 'all', title: trans('All contacts')},
    {id: 'standing', title: trans('Only With Standing Offset')},
])

const diff = (a,b) => a > b ? a - b : b - a

const filteredContacts = computed(() => {

    let unsortedContacts = props.contacts

    if(selected_filter.value === 'standing') {
        unsortedContacts =  _.filter(props.contacts, (contact) => {
            if(_.isNil(contact.corporation_standing) && _.isNil(contact.alliance_standing)) {
                return false
            }

            let standing = contact.standing

            if(standing === 0) {
                return false
            }

            let corp_standing = contact.corporation_standing != null ? contact.corporation_standing : 0
            let alliance_standing = contact.alliance_standing != null ? contact.alliance_standing : 0

            return !((diff(corp_standing,standing) === 0) || (diff(alliance_standing,standing) === 0));

        })
    }

    return _.chain(unsortedContacts)
        .sortBy(['standing', 'corporation_standing', 'alliance_standing'])
        .reverse()
        .value()
})
</script>
