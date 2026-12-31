<template>
  <Card
    as="ul"
    :padded="false"
    class="divide-y divide-line"
  >
    <ListRow
      v-for="character in characters"
      :key="character.character_id"
      external
      :href="$page.props.user.data.impersonating ? undefined : character.upgrade_url"
    >
      <template #leading>
        <EveImage
          class="shrink-0"
          :object="character"
          :size="256"
        />
      </template>
      <span class="block truncate font-medium text-content">{{ character.name }}</span>
      <span class="mt-1 flex items-center gap-1.5">
        <BriefcaseIcon
          class="h-5 w-5 shrink-0 text-content-subtle"
          aria-hidden="true"
        />
        <span class="truncate">{{ character.corporation }}</span>
      </span>
      <template #trailing>
        <ChevronRightIcon
          v-if="!$page.props.user.data.impersonating"
          class="h-5 w-5 shrink-0 text-content-subtle"
          aria-hidden="true"
        />
      </template>
    </ListRow>
  </Card>
</template>

<script setup>
import { BriefcaseIcon } from "@heroicons/vue/24/outline";
import { ChevronRightIcon } from "@heroicons/vue/20/solid";
import Card from "@/Shared/Layout/Cards/Card.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import EveImage from "@/Shared/EveImage.vue";

defineProps({
    characters: {
        type: Array,
        required: true
    }
});
</script>
