<template>
  <span class="inline-flex items-center gap-x-1.5 rounded-full bg-accent-soft py-0.5 pl-0.5 pr-1.5 text-xs font-medium text-accent-soft-content ring-1 ring-inset ring-accent-soft-hover">
    <EveImage
      :object="imageObject"
      :size="32"
      tailwind_class="h-5 w-5 rounded-full"
    />
    <span class="flex flex-col leading-tight">
      <span class="max-w-[12rem] truncate">{{ label }}</span>
      <span
        v-if="subText"
        class="max-w-[12rem] truncate text-[10px]"
      >{{ subText }}</span>
    </span>
    <button
      type="button"
      class="ml-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-accent-soft-content hover:bg-accent-soft-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
      @click="$emit('remove', entity.id)"
    >
      <span class="sr-only">{{ trans('Remove :name', { name: label }) }}</span>
      <svg
        class="h-2 w-2"
        stroke="currentColor"
        fill="none"
        viewBox="0 0 8 8"
        aria-hidden="true"
      >
        <path
          stroke-linecap="round"
          stroke-width="1.5"
          d="M1 1l6 6m0-6L1 7"
        />
      </svg>
    </button>
  </span>
</template>

<script setup>
import EveImage from "@/Shared/EveImage.vue";
import { computed, ref, watch } from "vue";
import { useTranslations } from "@/composables/useTranslations";
import { useResolveEntity } from "@/Functions/useResolveEntity";

const props = defineProps({
    // { id, name, category, ... } — a search result or a loaded selection.
    entity: { type: Object, required: true },
});

defineEmits(["remove"]);

const { trans } = useTranslations();

// EveImage keys off `<category>_id`. Search results already carry it; loaded selections only have
// `{id, name, category}`, so derive it here to render the portrait/logo in both flows.
const imageObject = computed(() => {
    const category = props.entity?.category;

    if (! category) {
        return props.entity;
    }

    return { ...props.entity, [`${category}_id`]: props.entity.id };
});

// A loaded selection can reference an entity the app has never persisted (added by id via ESI
// search), so it carries no name. Resolve it lazily by id through the cached resolve.id endpoint —
// the portrait already renders from the id alone. Mirrors EntityChip.
const resolveEntity = useResolveEntity();

const resolvedName = ref(null);

watch(() => props.entity, async (entity) => {
    if (entity?.name || ! entity?.id) {
        return;
    }

    const data = await resolveEntity(entity.id);
    resolvedName.value = data?.name ?? null;
}, { immediate: true });

const label = computed(() => props.entity?.name ?? resolvedName.value ?? props.entity?.id);

// Corp/alliance context, shown only when the entity carries it.
const subText = computed(() => {
    const corporation = props.entity?.corporation?.name ?? props.entity?.corporation;
    const alliance = props.entity?.alliance?.name ?? props.entity?.alliance;

    return [corporation, alliance].filter((value) => typeof value === "string").join(" · ");
});
</script>
