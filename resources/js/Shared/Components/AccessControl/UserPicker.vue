<template>
  <ComboboxField
    v-model:query="query"
    type="search"
    floating
    open-on-click
    hide-label
    :label="trans('web::access_control.moderate.search_users')"
    :placeholder="trans('web::access_control.moderate.search_users')"
    :options="results"
    :empty-text="hasAnswer ? trans('web::access_control.moderate.no_results') : ''"
    @update:model-value="select"
  >
    <template #option="{ option: user, active }">
      <div class="flex items-center gap-3">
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
            :class="active ? 'text-solid-content' : 'text-content-muted'"
          >
            {{ altNames(user) }}
          </div>
        </div>
      </div>
    </template>
  </ComboboxField>
</template>

<script setup>
import { ref, watch } from "vue";
import { watchDebounced } from "@vueuse/core";
import { useHttp } from "@inertiajs/vue3";
import EveImage from "@/Shared/EveImage.vue";
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import { useTranslations } from "@/composables/useTranslations";
import ListUserController from "@/actions/Seatplus/Web/Http/Controllers/AccessControl/ListUserController";

const emit = defineEmits(["select"]);
const { trans } = useTranslations();

const http = useHttp({});
const query = ref("");
const results = ref([]);
const hasAnswer = ref(false);

function select(user) {
    emit("select", user.id);
    query.value = "";
}

// The user's other characters, so you can tell who you're picking even when you searched by an alt.
const altNames = (user) => (user.characters ?? [])
    .filter((character) => character.character_id !== user.mainCharacter?.character_id)
    .map((character) => character.name)
    .filter(Boolean)
    .join(", ");

const searchName = () => query.value.trim();

// Enter would otherwise pick from the list of the previous name.
watch(query, () => {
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
}, { debounce: 300 });
</script>
