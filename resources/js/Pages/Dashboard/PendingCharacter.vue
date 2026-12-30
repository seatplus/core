<template>
  <LeftAligned>
    <template #header>
      <EntityBlock :entity="character" />
    </template>
    <div
      class="px-4 py-5 sm:px-6"
      role="status"
    >
      <p class="text-sm text-gray-500">
        Loading character data
      </p>
      <div
        class="mt-4 space-y-3 animate-pulse"
        aria-hidden="true"
      >
        <div class="h-4 w-3/4 rounded-sm bg-gray-200" />
        <div class="h-4 w-1/2 rounded-sm bg-gray-200" />
      </div>
    </div>
  </LeftAligned>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import LeftAligned from "@/Shared/Layout/DataDisplay/LeftAligned.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { useResolveEntity } from "@/Functions/useResolveEntity";

const props = defineProps({
    characterId: {
        type: Number,
        required: true
    }
});

const resolveEntity = useResolveEntity();

const name = ref('New character');

const character = computed(() => ({ character_id: props.characterId, name: name.value }));

onMounted(async () => {
    const entity = await resolveEntity(props.characterId);

    name.value = entity?.name ?? name.value;
});
</script>
