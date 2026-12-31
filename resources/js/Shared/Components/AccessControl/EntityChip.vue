<template>
  <span
    class="inline-flex max-w-full items-center gap-x-1 rounded-md py-0.5 pl-0.5 pr-1.5 text-xs font-medium"
    :class="variantClasses[variant]"
  >
    <EveImage
      class="shrink-0"
      :object="imageObject"
      :size="32"
      tailwind_class="h-4 w-4 rounded-full"
    />
    <span class="min-w-0 wrap-break-word">{{ label }}</span>
  </span>
</template>

<script setup>
import EveImage from "@/Shared/EveImage.vue";
import { computed, ref, watch } from "vue";
import { useResolveEntity } from "@/Functions/useResolveEntity";

const props = defineProps({
    // { id, name, category | entity_type }
    entity: { type: Object, required: true },
    variant: {
        type: String,
        default: "accent",
        validator: (variant) => ["accent", "warning", "danger"].includes(variant),
    },
});

const variantClasses = {
    accent: "bg-accent-soft text-accent-soft-content",
    warning: "bg-warning-surface text-warning-content",
    danger: "bg-danger-surface text-danger-content",
};

// EveImage keys off `<category>_id`. Form selections carry `category`; resource entities carry
// `entity_type` — support both so the portrait/logo renders in every flow.
const imageObject = computed(() => {
    const category = props.entity?.category ?? props.entity?.entity_type;

    if (! category) {
        return props.entity;
    }

    return { ...props.entity, [`${category}_id`]: props.entity.id };
});

// Affiliations can reference an entity the app has never persisted (e.g. a character/corp added by
// id via ESI search), so the resource carries no name. Resolve it lazily by id through the cached
// resolve.id endpoint — the portrait already renders from the id alone.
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
</script>
