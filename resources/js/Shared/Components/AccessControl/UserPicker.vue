<template>
  <div
    ref="root"
    class="relative"
  >
    <input
      ref="input"
      v-model="query"
      v-bind="inputAttributes"
      type="search"
      :placeholder="trans('web::access_control.moderate.search_users')"
      :aria-label="trans('web::access_control.moderate.search_users')"
      class="block w-full rounded-md border-line-strong text-sm shadow-xs focus:border-focus focus:ring-focus"
      @click="open"
      @keydown="onKeydown"
    >
    <div
      v-if="isOpen"
      class="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-md bg-surface-overlay py-1 shadow-lg ring-1 ring-line"
      @mousedown.prevent
    >
      <ul
        v-if="hasList"
        :id="listId"
        role="listbox"
        :aria-label="trans('web::access_control.moderate.search_users')"
      >
        <li
          v-for="(user, index) in results"
          :id="optionId(index)"
          :key="user.id"
          role="option"
          :aria-selected="index === activeIndex"
          class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm"
          :class="index === activeIndex ? 'bg-accent-solid text-solid-content' : 'text-content'"
          @mousemove="activeIndex = index"
          @click="select(user)"
        >
          <EveImage
            v-if="user.mainCharacter"
            class="shrink-0"
            :object="{ ...user.mainCharacter, name: '' }"
            :size="64"
            tailwind_class="h-6 w-6 rounded-full"
          />
          <span
            v-else
            class="h-6 w-6 shrink-0 rounded-full bg-surface-strong"
          />
          <div class="min-w-0">
            <div class="truncate">
              {{ user.mainCharacter?.name ?? `#${user.id}` }}
            </div>
            <div
              v-if="altNames(user)"
              class="truncate text-xs"
              :class="index === activeIndex ? 'text-solid-content' : 'text-content-muted'"
            >
              {{ altNames(user) }}
            </div>
          </div>
        </li>
      </ul>
      <p
        v-else
        role="status"
        class="px-3 py-2 text-sm text-content-muted"
      >
        {{ trans('web::access_control.moderate.no_results') }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from "vue";
import { watchDebounced } from "@vueuse/core";
import { useHttp } from "@inertiajs/vue3";
import EveImage from "@/Shared/EveImage.vue";
import { useCombobox } from "@/composables/useCombobox";
import { useTranslations } from "@/composables/useTranslations";
import ListUserController from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/ListUserController";

const emit = defineEmits(["select"]);
const { trans } = useTranslations();

const http = useHttp({});
const root = ref(null);
const input = ref(null);
const query = ref("");
const results = ref([]);
const hasAnswer = ref(false);

const { listId, isOpen, hasList, activeIndex, optionId, inputAttributes, open, close, select, onKeydown } = useCombobox({
    root,
    options: results,
    canOpen: () => hasAnswer.value,
    onSelect: (user) => {
        emit("select", user.id);
        query.value = "";
    },
});

// The user's other characters, so you can tell who you're picking even when you searched by an alt.
const altNames = (user) => (user.characters ?? [])
    .filter((character) => character.character_id !== user.mainCharacter?.character_id)
    .map((character) => character.name)
    .filter(Boolean)
    .join(", ");

const searchName = () => query.value.trim();

// Enter would otherwise pick from the list of the previous name.
watch(query, () => {
    close();
    results.value = [];
    hasAnswer.value = false;
});

watchDebounced(query, async () => {
    const name = searchName();

    if (name.length < 3) {
        return;
    }

    const response = await http.get(ListUserController.url({ query: { name } }));

    if (searchName() !== name) {
        return;
    }

    results.value = response?.data ?? [];
    hasAnswer.value = true;

    // The list would stay open behind a user who has left the field.
    if (document.activeElement === input.value) {
        isOpen.value = true;
    }
}, { debounce: 300 });
</script>
