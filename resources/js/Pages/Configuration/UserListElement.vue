<template>
  <ListRow>
    <EntityBlock :entity="user.mainCharacter" />
    <p
      v-if="otherCharacters.length > 0"
      class="mt-1 ml-16 wrap-break-word"
    >
      {{ trans('Also: :names', { names: otherCharacters.map((character) => character.name).join(', ') }) }}
    </p>
    <template #trailing>
      <Button
        :href="impersonate.url(user.id)"
        method="post"
        button-size="xs"
        class="shrink-0"
      >
        {{ trans('Impersonate') }}
      </Button>
    </template>
  </ListRow>
</template>

<script setup>
import { computed } from "vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import Button from "@/Shared/Layout/Button.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import { impersonate } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/SeatPlusController";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    user: {
        type: Object,
        required: true
    }
});

const { trans } = useTranslations()

const otherCharacters = computed(() => props.user.characters.filter(
    (character) => character.character_id !== props.user.mainCharacter.character_id
))
</script>
