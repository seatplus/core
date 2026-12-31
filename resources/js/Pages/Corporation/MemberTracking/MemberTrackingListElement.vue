<template>
  <li
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="hidden sm:grid grid-cols-12 items-center text-sm text-content-secondary"
  >
    <div class="px-3 py-1 col-span-3">
      <EntityBlock
        v-if="member.character"
        :entity="member.character"
        :image-size="8"
        name-font-size="sm"
      />
      <EntityByIdBlock
        v-else
        :id="member.character_id"
        :with-sub-text="false"
        :image-size="8"
        name-font-size="sm"
      />
    </div>

    <div class="px-3 py-1 col-span-3 wrap-break-word">
      {{ locationName }}
    </div>

    <div class="px-3 py-1 col-span-2">
      <EntityBlock
        :entity="{type_id: member.ship_type_id, name: member.ship?.name ?? trans('Unknown Ship')}"
        :image-size="6"
        name-font-size="sm"
      />
    </div>
    <div class="px-3 py-1 col-span-2">
      <Time
        format="YYYY-MM-DD HH:mm:ss"
        :timestamp="member.start_date"
      />
    </div>

    <div class="px-3 py-1 col-span-2">
      <Time
        format="YYYY-MM-DD HH:mm:ss"
        :timestamp="member.logon_date"
      />
    </div>
  </li>
</template>

<script setup>
import { computed } from "vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import Time from "@/Shared/Time.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    member: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
});

const locationName = computed(() => props.member.location?.name ?? trans('Unknown Location'))
</script>