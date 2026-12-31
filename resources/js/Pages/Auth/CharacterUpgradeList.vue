<template>
  <ul class="divide-y divide-line overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line">
    <li
      v-for="character in characters"
      :key="character.character_id"
    >
      <component
        :is="$page.props.user.data.impersonating ? 'div' : 'a'"
        :href="$page.props.user.data.impersonating ? undefined : character.upgrade_url"
        class="flex items-center gap-4 px-4 py-4 sm:px-6"
        :class="{ 'transition-colors duration-150 hover:bg-surface-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus': !$page.props.user.data.impersonating }"
      >
        <EveImage
          class="shrink-0"
          :object="character"
          :size="256"
        />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium text-content">
            {{ character.name }}
          </p>
          <p class="mt-1 flex items-center gap-1.5 text-sm text-content-muted">
            <BriefcaseIcon
              class="h-5 w-5 shrink-0 text-content-subtle"
              aria-hidden="true"
            />
            <span class="truncate">{{ character.corporation }}</span>
          </p>
        </div>
        <ChevronRightIcon
          v-if="!$page.props.user.data.impersonating"
          class="h-5 w-5 shrink-0 text-content-subtle"
          aria-hidden="true"
        />
      </component>
    </li>
  </ul>
</template>

<script setup>
import { BriefcaseIcon } from "@heroicons/vue/24/outline";
import { ChevronRightIcon } from "@heroicons/vue/20/solid";
import EveImage from "@/Shared/EveImage.vue";

defineProps({
    characters: {
        type: Array,
        required: true
    }
});
</script>
