<template>
  <LeftAligned>
    <template #header>
      <EntityBlock :entity="character" />
    </template>
    <div
      class="sm:px-6 sm:py-5"
      role="status"
    >
      <p class="text-sm text-content-muted">
        {{ trans('Loading character data') }}
      </p>
      <div
        class="mt-4 space-y-3 animate-pulse"
        aria-hidden="true"
      >
        <div class="h-4 w-3/4 rounded-sm bg-surface-strong" />
        <div class="h-4 w-1/2 rounded-sm bg-surface-strong" />
      </div>
    </div>
  </LeftAligned>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import LeftAligned from "@/Shared/Layout/DataDisplay/LeftAligned.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { useResolveEntity } from "@/Functions/useResolveEntity";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    characterId: {
        type: Number,
        required: true
    }
});

const resolveEntity = useResolveEntity();

const name = ref('');

const character = computed(() => ({ character_id: props.characterId, name: name.value || trans('New character') }));

onMounted(async () => {
    const entity = await resolveEntity(props.characterId);

    name.value = entity?.name ?? name.value;
});
</script>
