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
          <h2 class="min-w-0 text-lg leading-6 font-medium text-content wrap-break-word">
            [{{ corporation.ticker }}] {{ corporation.name }}
          </h2>
        </div>
        <input
          v-if="!hasNoMembers"
          v-model="search"
          type="search"
          :aria-label="`Search members of ${corporation.name}`"
          placeholder="Search member…"
          class="block w-full rounded-md border-line-strong text-sm shadow-xs focus:border-focus focus:ring-focus sm:w-56 sm:shrink-0"
        >
      </div>
    </template>

    <DeferredContent data="members">
      <p
        v-if="members.length === 0"
        class="p-6 text-center text-sm text-content-muted"
      >
        {{ hasNoMembers ? 'This corporation has no registered members.' : 'No members found.' }}
      </p>

      <ul
        v-else
        role="list"
        class="divide-y divide-line"
      >
        <li
          v-for="member in members"
          :key="member.id"
          class="flex items-start gap-4 px-4 py-4 sm:items-center sm:px-6"
        >
          <EveImage
            :object="{ character_id: member.main_character?.character_id, name: '' }"
            :size="64"
            class="shrink-0"
            tailwind_class="h-10 w-10 rounded-full"
          />
          <div class="flex min-w-0 grow flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
            <div class="min-w-0 grow">
              <p class="text-sm font-semibold text-content wrap-break-word">
                {{ member.main_character?.name ?? 'Unknown' }}
              </p>
              <p class="text-sm text-content-secondary">
                {{ member.count_complete }}/{{ member.count_total }} characters compliant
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
                {{ readableEnum(member.employment_status) }}
              </Badge>
              <Badge :variant="member.count_missing === 0 ? 'success' : 'warning'">
                {{ complianceLabel(member.count_missing) }}
              </Badge>
            </div>
          </div>
          <Link
            :href="member.inspect_url"
            :aria-label="`Inspect ${member.main_character?.name ?? 'Unknown'}`"
            class="shrink-0 rounded-sm text-sm font-medium text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          >
            Inspect
          </Link>
        </li>
      </ul>
    </DeferredContent>
  </CardWithHeader>
</template>

<script setup>
import { computed, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { readableEnum } from "@/Functions/readableEnum";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import EveImage from "@/Shared/EveImage.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";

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
    return "(no activity)";
  }

  const days = Math.floor((Date.now() - new Date(lastLogon).getTime()) / 86400000);
  return days <= 0 ? "(today)" : `(${days}d ago)`;
}

function complianceLabel(missing) {
  if (missing === 0) {
    return "Compliant";
  }

  return `${missing} ${missing === 1 ? "character" : "characters"} missing scopes`;
}

const statusVariants = {
  active: "success",
  suspended: "warning",
  alumni: "neutral",
};
</script>
