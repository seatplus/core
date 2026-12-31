<template>
  <li class="flex items-center gap-4 px-4 py-4 sm:px-6">
    <div class="min-w-0 flex-1">
      <EntityBlock :entity="user.mainCharacter" />
      <p
        v-if="otherCharacters.length > 0"
        class="mt-1 ml-16 text-sm text-content-muted wrap-break-word"
      >
        Also: {{ otherCharacters.map((character) => character.name).join(', ') }}
      </p>
    </div>
    <Button
      :href="impersonate.url(user.id)"
      method="post"
      type="button"
      button-size="xs"
      class="shrink-0"
    >
      Impersonate
    </Button>
  </li>
</template>

<script setup>
import { computed } from "vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import Button from "@/Shared/Layout/Button.vue";
import { impersonate } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/SeatPlusController";

const props = defineProps({
    user: {
        type: Object,
        required: true
    }
});

const otherCharacters = computed(() => props.user.characters.filter(
    (character) => character.character_id !== props.user.mainCharacter.character_id
))
</script>
