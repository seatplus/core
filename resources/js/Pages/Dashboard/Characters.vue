<template>
  <div class="space-y-2">
    <SectionHeading
      :level="3"
      :description="trans('Below you find all characters you have added to this seatplus instance')"
    >
      {{ trans('Characters') }}
    </SectionHeading>
    <ul class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
      <li
        v-for="character in characters"
        :key="character.character_id"
        data-test="character-card"
      >
        <LeftAligned>
          <template #header>
            <EntityBlock :entity="character" />
          </template>
          <div
            v-if="character.balance"
            :class="rowClass"
          >
            <dt class="text-sm text-content-muted">
              {{ trans('Balance') }}
            </dt>
            <dd class="font-semibold tabular-nums text-content">
              ISK {{ formatNumber(character.balance.balance) }}
            </dd>
          </div>
          <div
            v-if="character.batch_update"
            :class="rowClass"
          >
            <dt class="text-sm text-content-muted">
              {{ trans(character.batch_update.finished_at ? 'Last update' : 'Update started') }}
            </dt>
            <dd class="text-sm text-content-secondary">
              <Time :timestamp="character.batch_update.finished_at ?? character.batch_update.started_at" />
            </dd>
          </div>
          <div :class="rowClass">
            <dt class="text-sm text-content-muted">
              {{ trans('Created') }}
            </dt>
            <dd class="text-sm text-content-secondary">
              <Time :timestamp="character.birthday" />
            </dd>
          </div>
        </LeftAligned>
      </li>
      <li
        v-for="characterId in pendingCharacterIds"
        :key="characterId"
      >
        <PendingCharacter :character-id="characterId" />
      </li>
      <li v-if="!$page.props.user.data.impersonating">
        <a
          :href="ssoUrl"
          class="flex h-full w-full items-center justify-center gap-2 rounded-lg border-2 border-dashed border-line-strong px-4 py-6 text-sm font-medium text-accent transition-colors duration-150 hover:border-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
          <UserPlusIcon
            class="h-5 w-5"
            aria-hidden="true"
          />
          {{ trans('Add characters') }}
        </a>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { UserPlusIcon } from "@heroicons/vue/20/solid";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import LeftAligned from "@/Shared/Layout/DataDisplay/LeftAligned.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import Time from "@/Shared/Time.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import PendingCharacter from "./PendingCharacter.vue";
import RedirectSSOController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/RedirectSSOController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const { formatNumber } = useLocaleFormat()

defineProps({
    characters: {
        type: Array,
        required: true
    },
    pendingCharacterIds: {
        type: Array,
        default: () => []
    },
    enlistments: {
        type: Array,
        default: () => []
    }
});

const rowClass = 'flex flex-wrap items-baseline justify-between gap-x-4 py-2 sm:px-6 sm:py-3'

const ssoUrl = computed(() => RedirectSSOController.url())
</script>
