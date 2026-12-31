<template>
  <CardWithHeader>
    <template #header>
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
        <div class="flex min-w-0 grow items-center gap-4">
          <EveImage
            :object="{ corporation_id: corporation.corporation_id, name: '' }"
            :size="64"
            class="shrink-0"
            tailwind_class="h-10 w-10 rounded-full"
          />
          <SectionHeading class="min-w-0">
            [{{ corporation.ticker }}] {{ corporation.name }}
          </SectionHeading>
        </div>
        <TextField
          v-if="!hasNoMembers"
          v-model="search"
          type="search"
          :label="trans('Search members of :name', { name: corporation.name })"
          hide-label
          :placeholder="trans('Search member…')"
          class="w-full sm:w-56 sm:shrink-0"
        />
      </div>
    </template>

    <DeferredContent data="members">
      <EmptyState
        v-if="members.length === 0"
        :title="trans(hasNoMembers ? 'This corporation has no registered members.' : 'No members found.')"
      />

      <ul
        v-else
        role="list"
        class="divide-y divide-line"
      >
        <ListRow
          v-for="member in members"
          :key="member.id"
        >
          <template #leading>
            <EveImage
              :object="{ character_id: member.main_character?.character_id, name: '' }"
              :size="64"
              class="shrink-0 self-start sm:self-center"
              tailwind_class="h-10 w-10 rounded-full"
            />
          </template>
          <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
            <div class="min-w-0 grow">
              <p class="text-sm font-semibold text-content wrap-break-word">
                {{ member.main_character?.name ?? trans('Unknown') }}
              </p>
              <p class="text-sm text-content-secondary">
                {{ trans(':complete/:total characters compliant', { complete: member.count_complete, total: member.count_total }) }}
              </p>
              <ul
                role="list"
                class="mt-1 flex flex-wrap gap-x-4 text-xs text-content-muted"
              >
                <li
                  v-for="character in member.characters"
                  :key="character.character_id"
                  class="min-w-0 wrap-break-word"
                >
                  {{ character.name }} {{ lastSeen(character.last_logon) }}
                </li>
              </ul>
            </div>
            <div class="flex flex-wrap gap-2 sm:shrink-0">
              <Badge
                v-if="member.employment_status"
                :variant="statusVariants[member.employment_status] ?? 'neutral'"
              >
                {{ statusLabels[member.employment_status] }}
              </Badge>
              <Badge :variant="member.count_missing === 0 ? 'success' : 'warning'">
                {{ complianceLabel(member.count_missing) }}
              </Badge>
            </div>
          </div>
          <template #trailing>
            <Button
              as="a"
              variant="link"
              :href="member.inspect_url"
              :aria-label="trans('Inspect :name', { name: member.main_character?.name ?? trans('Unknown') })"
              class="shrink-0 self-start sm:self-center"
            >
              {{ trans('Inspect') }}
            </Button>
          </template>
        </ListRow>
      </ul>
    </DeferredContent>
  </CardWithHeader>
</template>

<script setup>
import { computed, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import EveImage from "@/Shared/EveImage.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans, trans_choice } = useTranslations();

const props = defineProps({
  corporation: {
    required: true,
    type: Object,
  },
});

const page = usePage();
const search = ref("");

// Members arrive as a deferred page prop keyed by corporation_id — undefined until it loads.
const corporationMembers = computed(() => page.props.members?.[props.corporation.corporation_id]);
const hasNoMembers = computed(() => corporationMembers.value?.length === 0);

// Filter client-side — the member set per corporation is bounded, so no search round-trip is needed.
const members = computed(() => {
  const list = corporationMembers.value ?? [];
  const term = search.value.trim().toLowerCase();

  if (!term) {
    return list;
  }

  return list.filter((member) =>
    (member.main_character?.name ?? "").toLowerCase().includes(term)
    || (member.characters ?? []).some((character) => (character.name ?? "").toLowerCase().includes(term)),
  );
});

function lastSeen(lastLogon) {
  if (!lastLogon) {
    return trans('(no activity)');
  }

  const days = Math.floor((Date.now() - new Date(lastLogon).getTime()) / 86400000);
  return days <= 0 ? trans('(today)') : trans('(:daysd ago)', { days });
}

function complianceLabel(missing) {
  if (missing === 0) {
    return trans('Compliant');
  }

  return trans_choice(':count character missing scopes|:count characters missing scopes', missing);
}

const statusLabels = computed(() => ({
  active: trans('Active'),
  suspended: trans('Suspended'),
  alumni: trans('Alumni'),
}));

const statusVariants = {
  active: "success",
  suspended: "warning",
  alumni: "neutral",
};
</script>
