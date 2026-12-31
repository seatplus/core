<template>
  <ListRow>
    <template #leading>
      <EveImage
        v-if="member.character.character_id"
        :object="member.character"
        :size="64"
        class="shrink-0 self-start sm:self-center"
        tailwind_class="h-8 w-8 rounded-full"
      />
      <span
        v-else
        class="h-8 w-8 shrink-0 self-start rounded-full bg-surface-strong sm:self-center"
      />
    </template>
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <div class="min-w-0 grow basis-36">
        <div class="flex items-center gap-2">
          <span class="truncate font-medium text-content">
            {{ member.character.name ?? '—' }}
          </span>
          <Badge
            v-if="badge"
            variant="warning"
          >
            {{ badge }}
          </Badge>
        </div>
        <div
          v-if="altNames"
          class="truncate text-xs"
        >
          {{ altNames }}
        </div>
      </div>
      <div class="flex shrink-0 items-center gap-2">
        <slot />
      </div>
    </div>
  </ListRow>
</template>

<script setup>
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";

const props = defineProps({
    // { user_id, status, can_moderate, character: { character_id, name }, characters: [{ character_id, name }] }
    member: {
        type: Object,
        required: true,
    },
    badge: {
        type: String,
        default: null,
    },
});

// The user's other characters (everything except the main), shown as subtext — same as the picker.
const altNames = computed(() => (props.member.characters ?? [])
    .filter((character) => character.character_id !== props.member.character.character_id)
    .map((character) => character.name)
    .filter(Boolean)
    .join(", "));
</script>
