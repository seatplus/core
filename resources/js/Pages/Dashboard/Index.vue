<template>
  <div class="space-y-3">
    <PageHeader :page-title="pageTitle" />

    <div class="divide-y">
      <Characters
        :characters="characters"
        :pending-character-ids="pending_character_ids"
        class="py-4"
      />
    </div>
  </div>
</template>

<script setup>
import { computed, watch } from "vue";
import { usePoll } from "@inertiajs/vue3";
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import Characters from "./Characters.vue"

const props = defineProps({
    characters: {
        type: Array,
        default: () => []
    },
    // eslint-disable-next-line vue/prop-name-casing -- Inertia props are snake_case
    pending_character_ids: {
        type: Array,
        default: () => []
    },
});

const pageTitle = 'Home'

const { start, stop } = usePoll(3000, { only: ['characters', 'pending_character_ids'] }, { autoStart: false });

// The info arrives first, corporation and balance follow until the batch is finished.
const isLoading = computed(() => props.pending_character_ids.length > 0
    || props.characters.some(({ batch_update }) => batch_update && !batch_update.finished_at));

watch(isLoading, (loading) => loading ? start() : stop(), { immediate: true });
</script>

<style scoped>

</style>
